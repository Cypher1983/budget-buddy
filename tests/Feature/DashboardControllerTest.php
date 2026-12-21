<?php

namespace Tests\Feature;

use App\Models\BudgetCategory;
use App\Models\BudgetEntry;
use App\Models\MonthlyBudget;
use App\Models\User;
use Database\Seeders\BudgetCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_an_empty_budget_without_creating_one(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/dashboard?month=2026-12');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('budget.month', '2026-12')
            ->where('budget.currency', 'ZAR')
            ->where('budget.income', [])
            ->where('budget.expenses', [])
            ->where('budget.persisted', false)
            ->where('budget.revision', 0)
            ->has('categories', 10));
        $this->assertDatabaseCount('monthly_budgets', 0);
    }

    public function test_budget_updates_persist_entries_and_currency(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();
        $housing = BudgetCategory::query()->where('name', 'Housing')->firstOrFail();

        $response = $this->actingAs($user)->put('/dashboard/2026-12/entries', [
            'currency' => 'USD',
            'revision' => 0,
            'income' => [
                ['name' => 'Salary', 'budgeted_amount' => '5000.00', 'actual_amount' => '4900.00'],
            ],
            'expenses' => [
                [
                    'name' => 'Rent',
                    'category_id' => $housing->id,
                    'budgeted_amount' => '1800.00',
                    'actual_amount' => '1800.00',
                ],
            ],
        ]);

        $response->assertRedirect('/dashboard?month=2026-12');
        $budget = MonthlyBudget::query()
            ->where('user_id', $user->id)
            ->where('month_start', '2026-12-01')
            ->firstOrFail();
        $this->assertDatabaseHas('monthly_budgets', [
            'id' => $budget->id,
            'currency' => 'USD',
        ]);
        $this->assertDatabaseHas('budget_entries', [
            'monthly_budget_id' => $budget->id,
            'category_id' => null,
            'entry_type' => 'income',
            'name' => 'Salary',
            'budgeted_amount' => '5000.00',
            'actual_amount' => '4900.00',
        ]);
        $this->assertDatabaseHas('budget_entries', [
            'monthly_budget_id' => $budget->id,
            'category_id' => $housing->id,
            'entry_type' => 'expense',
            'name' => 'Rent',
            'budgeted_amount' => '1800.00',
            'actual_amount' => '1800.00',
        ]);
    }

    public function test_soft_deleted_categories_are_rejected_and_hidden(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();
        $food = BudgetCategory::query()->where('name', 'Food')->firstOrFail();
        $food->delete();

        $this->actingAs($user)->from('/dashboard?month=2026-12')
            ->put('/dashboard/2026-12/entries', [
                'currency' => 'ZAR',
                'revision' => 0,
                'income' => [],
                'expenses' => [
                    ['name' => 'Groceries', 'category_id' => $food->id, 'budgeted_amount' => '10.00', 'actual_amount' => null],
                ],
            ])
            ->assertSessionHasErrors('expenses.0.category_id');

        $categoryNames = collect(
            $this->get('/dashboard?month=2026-12')->assertOk()->viewData('page')['props']['categories']
        )->pluck('name');

        $this->assertCount(9, $categoryNames);
        $this->assertFalse($categoryNames->contains('Food'));
    }

    public function test_saving_twice_replaces_entries_without_leaving_soft_deleted_rows(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();
        $food = BudgetCategory::query()->where('name', 'Food')->firstOrFail();

        $payload = fn (int $revision): array => [
            'currency' => 'EUR',
            'revision' => $revision,
            'income' => [
                ['name' => 'Pay', 'budgeted_amount' => '3000.00', 'actual_amount' => '2900.00'],
            ],
            'expenses' => [
                ['name' => 'Groceries', 'category_id' => $food->id, 'budgeted_amount' => '400.00', 'actual_amount' => '325.50'],
            ],
        ];

        $this->actingAs($user)->put('/dashboard/2026-12/entries', $payload(0))->assertRedirect();
        $this->put('/dashboard/2026-12/entries', $payload(1))->assertRedirect();

        $this->assertSame(2, BudgetEntry::withTrashed()->count());
        $this->assertSame(0, BudgetEntry::onlyTrashed()->count());
    }

    public function test_soft_deleted_entries_are_not_shown_on_the_dashboard(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();
        $food = BudgetCategory::query()->where('name', 'Food')->firstOrFail();

        $this->actingAs($user)->put('/dashboard/2026-12/entries', [
            'currency' => 'EUR',
            'revision' => 0,
            'income' => [],
            'expenses' => [
                ['name' => 'Groceries', 'category_id' => $food->id, 'budgeted_amount' => '400.00', 'actual_amount' => '325.50'],
            ],
        ])->assertRedirect();

        BudgetEntry::query()->where('name', 'Groceries')->firstOrFail()->delete();

        $this->get('/dashboard?month=2026-12')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('budget.expenses', 0));
    }

    public function test_new_month_copies_planned_entries_and_clears_actuals(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();
        $food = BudgetCategory::query()->where('name', 'Food')->firstOrFail();

        $this->actingAs($user)->put('/dashboard/2026-12/entries', [
            'currency' => 'EUR',
            'revision' => 0,
            'income' => [
                ['name' => 'Pay', 'budgeted_amount' => '3000.00', 'actual_amount' => '2900.00'],
            ],
            'expenses' => [
                [
                    'name' => 'Groceries',
                    'category_id' => $food->id,
                    'budgeted_amount' => '400.00',
                    'actual_amount' => '325.50',
                ],
            ],
        ])->assertRedirect();

        $response = $this->get('/dashboard?month=2027-01&from=2026-12');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('budget.month', '2027-01')
            ->where('budget.persisted', false)
            ->where('budget.currency', 'EUR')
            ->where('budget.income.0.actual_amount', null)
            ->where('budget.expenses.0.actual_amount', null)
            ->where('budget.expenses.0.budgeted_amount', '400.00'));

        $this->assertDatabaseMissing('monthly_budgets', ['month_start' => '2027-01-01']);
    }

    public function test_saving_never_touches_another_users_monthly_budget(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $budget = $owner->monthlyBudgets()->create(['month_start' => '2026-12-01', 'currency' => 'ZAR']);
        $entry = $budget->entries()->create([
            'entry_type' => 'income',
            'name' => 'Private salary',
            'budgeted_amount' => '1000.00',
        ]);

        $this->actingAs($otherUser)
            ->put('/dashboard/2026-12/entries', [
                'currency' => 'USD',
                'revision' => 0,
                'income' => [],
                'expenses' => [],
            ])
            ->assertSessionHasNoErrors();

        $this->assertModelExists($entry);
        $this->assertSame('ZAR', $budget->fresh()->currency);
        $this->assertSame(0, $budget->fresh()->revision);
        $this->assertDatabaseHas('monthly_budgets', ['user_id' => $otherUser->id, 'currency' => 'USD', 'revision' => 1]);
    }

    public function test_saving_a_month_outside_the_supported_range_is_not_found(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/dashboard/9999-12/entries', ['currency' => 'ZAR', 'revision' => 0, 'income' => [], 'expenses' => []])
            ->assertNotFound();

        $this->assertDatabaseCount('monthly_budgets', 0);
    }

    public function test_invalid_category_does_not_replace_existing_entries(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();

        $budget = $user->monthlyBudgets()->create(['month_start' => '2026-12-01', 'currency' => 'ZAR']);
        $existingEntry = $budget->entries()->create([
            'entry_type' => 'income',
            'name' => 'Existing income',
            'budgeted_amount' => '1000.00',
        ]);

        $this->actingAs($user)->from('/dashboard?month=2026-12')
            ->put('/dashboard/2026-12/entries', [
                'currency' => 'ZAR',
                'revision' => 0,
                'income' => [],
                'expenses' => [
                    [
                        'name' => 'Invalid expense',
                        'category_id' => 99999,
                        'budgeted_amount' => '10.00',
                        'actual_amount' => null,
                    ],
                ],
            ])
            ->assertSessionHasErrors('expenses.0.category_id');

        $this->assertModelExists($existingEntry);
    }

    public function test_save_with_a_stale_revision_is_rejected_and_keeps_existing_entries(): void
    {
        $this->seed(BudgetCategorySeeder::class);
        $user = User::factory()->create();

        $budget = $user->monthlyBudgets()->create(['month_start' => '2026-12-01', 'currency' => 'ZAR']);

        $payload = [
            'currency' => 'ZAR',
            'revision' => 0,
            'income' => [['name' => 'First save', 'budgeted_amount' => '100.00', 'actual_amount' => null]],
            'expenses' => [],
        ];

        $this->actingAs($user)->from('/dashboard?month=2026-12')
            ->put('/dashboard/2026-12/entries', $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $budget->fresh()->revision);

        $this->from('/dashboard?month=2026-12')
            ->put('/dashboard/2026-12/entries', [...$payload, 'income' => []])
            ->assertSessionHasErrors('revision');

        $this->assertDatabaseHas('budget_entries', ['monthly_budget_id' => $budget->id, 'name' => 'First save']);
        $this->assertSame(1, $budget->fresh()->revision);
    }

    public function test_dashboard_exposes_the_current_revision(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard?month=2026-12')
            ->assertInertia(fn (Assert $page) => $page->where('budget.revision', 0));
    }

    public function test_months_outside_the_supported_range_are_rejected_without_creating_budgets(): void
    {
        $user = User::factory()->create();

        foreach (['0001-01', '9999-12', now()->subYears(6)->format('Y-m'), now()->addYears(6)->format('Y-m')] as $month) {
            $this->actingAs($user)
                ->get('/dashboard?month='.$month)
                ->assertSessionHasErrors('month');
        }

        $this->assertDatabaseCount('monthly_budgets', 0);
    }

    public function test_months_at_the_edge_of_the_supported_range_are_accepted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard?month='.now()->addYears(5)->format('Y-m'))
            ->assertOk();
    }
}
