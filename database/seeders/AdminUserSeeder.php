<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $adminName = config('seeding.admin.name');
        $adminEmail = config('seeding.admin.email');
        $adminPassword = config('seeding.admin.password');

        if (! is_string($adminName) || trim($adminName) === '') {
            throw new RuntimeException('Set ADMIN_NAME to seed the admin user.');
        }

        if (! is_string($adminEmail) || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Set ADMIN_EMAIL to a valid email address to seed the admin user.');
        }

        if (! is_string($adminPassword) || $adminPassword === '') {
            throw new RuntimeException('Set ADMIN_PASSWORD in your local environment to seed the admin user.');
        }

        $admin = User::query()->firstOrNew(['email' => $adminEmail]);

        $admin->forceFill([
            'name' => $adminName,
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ]);

        if (! $admin->exists) {
            $admin->forceFill(['password' => $adminPassword]);
        }

        $admin->save();
    }
}
