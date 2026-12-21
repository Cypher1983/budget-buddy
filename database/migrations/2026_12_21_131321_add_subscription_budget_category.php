<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $timestamp = now();

        DB::table('budget_categories')->upsert([
            ['name' => 'Subscription', 'allocation_group' => 'want', 'color' => '#ffb86b', 'sort_order' => 9, 'created_at' => $timestamp, 'updated_at' => $timestamp],
        ], ['name'], ['allocation_group', 'color', 'sort_order', 'updated_at', 'deleted_at']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('budget_categories')->where('name', 'Subscription')->delete();
    }
};
