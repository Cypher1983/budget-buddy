<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_categories_and_admin_user_idempotently(): void
    {
        config([
            'seeding.admin.name' => 'Admin',
            'seeding.admin.email' => 'admin@budgetbuddy.app',
            'seeding.admin.password' => 'local-admin-test-password',
        ]);

        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('budget_categories', 10);
        $this->assertDatabaseHas('budget_categories', [
            'name' => 'Housing',
            'allocation_group' => 'need',
            'color' => '#8fd3ff',
            'sort_order' => 0,
        ]);
        $this->assertDatabaseHas('budget_categories', [
            'name' => 'Subscription',
            'allocation_group' => 'want',
            'color' => '#ffb86b',
            'sort_order' => 9,
        ]);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'name' => 'Admin',
            'email' => 'admin@budgetbuddy.app',
            'role' => 'admin',
        ]);

        $admin = User::query()->where('email', 'admin@budgetbuddy.app')->firstOrFail();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check('local-admin-test-password', $admin->password));
    }

    public function test_regular_users_cannot_assign_the_admin_role_through_mass_assignment(): void
    {
        $user = User::factory()->create();

        $user->fill(['role' => UserRole::Admin]);

        $this->assertSame(UserRole::User, $user->role);
        $this->assertFalse($user->isAdmin());
    }

    public function test_admin_user_seeder_requires_a_password(): void
    {
        config([
            'seeding.admin.name' => 'Admin',
            'seeding.admin.email' => 'admin@budgetbuddy.app',
            'seeding.admin.password' => null,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Set ADMIN_PASSWORD in your local environment to seed the admin user.');

        $this->seed(AdminUserSeeder::class);
    }

    public function test_admin_user_seeder_does_not_overwrite_an_existing_admin_password(): void
    {
        config([
            'seeding.admin.name' => 'Admin',
            'seeding.admin.email' => 'admin@budgetbuddy.app',
            'seeding.admin.password' => 'original-admin-password',
        ]);

        $this->seed(AdminUserSeeder::class);

        config(['seeding.admin.password' => 'different-admin-password']);

        $this->seed(AdminUserSeeder::class);

        $admin = User::query()->where('email', 'admin@budgetbuddy.app')->firstOrFail();

        $this->assertTrue(Hash::check('original-admin-password', $admin->password));
    }
}
