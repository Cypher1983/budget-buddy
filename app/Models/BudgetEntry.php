<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BudgetEntry extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'monthly_budget_id',
        'category_id',
        'entry_type',
        'name',
        'budgeted_amount',
        'actual_amount',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'budgeted_amount' => 'decimal:2',
            'actual_amount' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function monthlyBudget(): BelongsTo
    {
        return $this->belongsTo(MonthlyBudget::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BudgetCategory::class, 'category_id');
    }
}
