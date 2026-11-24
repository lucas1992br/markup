<?php

use App\Models\ExpenseCategory;
use App\Models\Marketplace;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;

test('creates an active admin with the admin role from env credentials', function () {
    config(['app.admin' => ['name' => 'Administradora', 'email' => 'admin@example.com', 'password' => 'senha-segura-123']]);

    $this->seed(RolePermissionSeeder::class);
    $this->seed(AdminUserSeeder::class);
    $this->seed(AdminUserSeeder::class);

    $admin = User::sole();

    expect($admin)
        ->name->toBe('Administradora')
        ->email->toBe('admin@example.com')
        ->is_active->toBeTrue()
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->roles()->count())->toBe(1)
        ->and(Hash::check('senha-segura-123', $admin->password))->toBeTrue();
});

test('skips without creating a user when env credentials are missing', function (array $credentials) {
    config(['app.admin' => $credentials]);

    $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
        ->expectsOutputToContain('AdminUserSeeder ignorado')
        ->assertSuccessful();

    expect(User::count())->toBe(0);
})->with([
    'none set' => [['name' => null, 'email' => null, 'password' => null]],
    'password missing' => [['name' => 'Admin', 'email' => 'admin@example.com', 'password' => '']],
]);

test('database seeder runs every seeder on an empty database and can run again', function () {
    config(['app.admin' => ['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'senha-segura-123']]);

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::sole()->hasRole('admin'))->toBeTrue()
        ->and(User::sole()->getAllPermissions())->toHaveCount(14)
        ->and(Marketplace::count())->toBe(3)
        ->and(ExpenseCategory::count())->toBe(6);
});
