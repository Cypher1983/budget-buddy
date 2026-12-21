<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BudgetCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $timestamp = now();

        DB::table('budget_categories')->upsert([
            ['name' => 'Housing', 'allocation_group' => 'need', 'color' => '#8fd3ff', 'sort_order' => 0, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Transport', 'allocation_group' => 'need', 'color' => '#6fb7ff', 'sort_order' => 1, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Food', 'allocation_group' => 'need', 'color' => '#7ee0c3', 'sort_order' => 2, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Bills', 'allocation_group' => 'need', 'color' => '#b8a6ff', 'sort_order' => 3, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Health', 'allocation_group' => 'need', 'color' => '#ffd27a', 'sort_order' => 4, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Debt', 'allocation_group' => 'save', 'color' => '#ff9e7a', 'sort_order' => 5, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Savings', 'allocation_group' => 'save', 'color' => '#9df29b', 'sort_order' => 6, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Personal', 'allocation_group' => 'want', 'color' => '#ff8fc2', 'sort_order' => 7, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Other', 'allocation_group' => 'want', 'color' => '#c9d6e6', 'sort_order' => 8, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['name' => 'Subscription', 'allocation_group' => 'want', 'color' => '#ffb86b', 'sort_order' => 9, 'created_at' => $timestamp, 'updated_at' => $timestamp],
        ], ['name'], ['allocation_group', 'color', 'sort_order', 'updated_at']);
    }
}
