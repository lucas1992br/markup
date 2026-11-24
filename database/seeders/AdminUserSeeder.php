<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Create the initial admin user from ADMIN_NAME / ADMIN_EMAIL / ADMIN_PASSWORD.
     *
     * Skips with a warning when any credential is missing, so no user is ever created
     * with a default password. Re-running keeps a single user and never resets its password.
     */
    public function run(): void
    {
        $name = config('app.admin.name');
        $email = config('app.admin.email');
        $password = config('app.admin.password');

        if (blank($name) || blank($email) || blank($password)) {
            $this->command?->warn('AdminUserSeeder ignorado: defina ADMIN_NAME, ADMIN_EMAIL e ADMIN_PASSWORD no .env.');

            return;
        }

        $admin = User::query()->firstOrNew(['email' => $email]);

        if (! $admin->exists) {
            $admin->forceFill([
                'name' => $name,
                'password' => $password,
                'email_verified_at' => now(),
            ]);
        }

        $admin->is_active = true;
        $admin->save();

        $admin->assignRole('admin');
    }
}
