<?php

namespace App\Http\Controllers;

use App\Models\BudgetCategory;
use App\Models\BudgetEntry;
use App\Models\MonthlyBudget;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const int MONTH_RANGE_YEARS = 5;

    private const array CURRENCIES = ['ZAR', 'USD', 'EUR', 'GBP'];

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'month' => ['nullable', ...$this->monthRules()],
            'from' => ['nullable', 'date_format:Y-m'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $month = $validated['month'] ?? now()->format('Y-m');

        $budget = $user->monthlyBudgets()->where('month_start', $month.'-01')->first();
        $persisted = $budget !== null;
        $entries = collect();

        if ($persisted) {
            $entries = $budget->entries()->orderBy('sort_order')->orderBy('id')->get();
        } else {
            $budget = new MonthlyBudget(['currency' => 'ZAR']);
            $sourceBudget = isset($validated['from'])
                ? $user->monthlyBudgets()->where('month_start', $validated['from'].'-01')->first()
                : null;

            if ($sourceBudget !== null) {
                $budget->currency = $sourceBudget->currency;
                $entries = $sourceBudget->entries()->orderBy('sort_order')->orderBy('id')->get()
                    ->map(fn (BudgetEntry $entry): BudgetEntry => new BudgetEntry([
                        'category_id' => $entry->category_id,
                        'entry_type' => $entry->entry_type,
                        'name' => $entry->name,
                        'budgeted_amount' => $entry->budgeted_amount,
                        'actual_amount' => null,
                    ]));
            }
        }

        return Inertia::render('Dashboard', [
            'user' => $user->only('name', 'email'),
            'budget' => [
                'month' => $month,
                'persisted' => $persisted,
                'currency' => $budget->currency,
                'revision' => $budget->revision,
                'income' => $entries
                    ->where('entry_type', 'income')
                    ->map(fn (BudgetEntry $entry): array => [
                        'id' => $entry->id,
                        'name' => $entry->name,
                        'budgeted_amount' => $entry->budgeted_amount,
                        'actual_amount' => $entry->actual_amount,
                    ])
                    ->values(),
                'expenses' => $entries
                    ->where('entry_type', 'expense')
                    ->map(fn (BudgetEntry $entry): array => [
                        'id' => $entry->id,
                        'name' => $entry->name,
                        'category_id' => $entry->category_id,
                        'budgeted_amount' => $entry->budgeted_amount,
                        'actual_amount' => $entry->actual_amount,
                    ])
                    ->values(),
            ],
            'categories' => BudgetCategory::query()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'allocation_group', 'color']),
        ]);
    }

    /**
     * @return list<string>
     */
    private function monthRules(): array
    {
        return [
            'date_format:Y-m',
            'after_or_equal:'.now()->subYears(self::MONTH_RANGE_YEARS)->format('Y-m'),
            'before_or_equal:'.now()->addYears(self::MONTH_RANGE_YEARS)->format('Y-m'),
        ];
    }

    public function update(Request $request, string $month): RedirectResponse
    {
        $validated = $request->validate([
            'currency' => ['required', Rule::in(self::CURRENCIES)],
            'revision' => ['required', 'integer', 'min:0'],
            'income' => ['present', 'array', 'max:100'],
            'income.*.name' => ['nullable', 'string', 'max:120'],
            'income.*.budgeted_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'income.*.actual_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'expenses' => ['present', 'array', 'max:500'],
            'expenses.*.name' => ['nullable', 'string', 'max:120'],
            'expenses.*.category_id' => ['required', 'integer', Rule::exists('budget_categories', 'id')->whereNull('deleted_at')],
            'expenses.*.budgeted_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'expenses.*.actual_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);

        /** @var User $user */
        $user = $request->user();
        abort_unless(Validator::make(['month' => $month], ['month' => $this->monthRules()])->passes(), 404);

        $budget = $user->monthlyBudgets()->firstOrCreate(
            ['month_start' => $month.'-01'],
            ['currency' => $validated['currency']],
        );

        $saved = DB::transaction(function () use ($budget, $validated): bool {
            $updated = MonthlyBudget::query()
                ->whereKey($budget->id)
                ->where('revision', $validated['revision'])
                ->update([
                    'currency' => $validated['currency'],
                    'revision' => $validated['revision'] + 1,
                ]);

            if ($updated === 0) {
                return false;
            }

            $budget->entries()->forceDelete();

            foreach ($validated['income'] as $sortOrder => $entry) {
                $budget->entries()->create([
                    'entry_type' => 'income',
                    'name' => $entry['name'] ?? '',
                    'budgeted_amount' => $entry['budgeted_amount'] ?? null,
                    'actual_amount' => $entry['actual_amount'] ?? null,
                    'sort_order' => $sortOrder,
                ]);
            }

            foreach ($validated['expenses'] as $sortOrder => $entry) {
                $budget->entries()->create([
                    'entry_type' => 'expense',
                    'name' => $entry['name'] ?? '',
                    'category_id' => $entry['category_id'],
                    'budgeted_amount' => $entry['budgeted_amount'] ?? null,
                    'actual_amount' => $entry['actual_amount'] ?? null,
                    'sort_order' => $sortOrder,
                ]);
            }

            return true;
        });

        if (! $saved) {
            throw ValidationException::withMessages([
                'revision' => 'This budget was changed somewhere else. Reload the page to see the latest version before editing.',
            ]);
        }

        return to_route('dashboard', ['month' => $month])->with('success', 'Budget saved.');
    }
}
