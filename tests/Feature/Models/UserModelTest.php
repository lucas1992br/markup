<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Activitylog\Models\Activity;

test('assigning financeiro grants exactly the permissions of the access matrix', function () {
    $user = User::factory()->create();

    $user->assignRole('financeiro');

    expect($user->getAllPermissions()->pluck('name')->sort()->values()->all())
        ->toBe(collect(RolePermissionSeeder::ROLE_PERMISSIONS['financeiro'])->sort()->values()->all())
        ->and($user->hasPermissionTo('manage-users'))->toBeFalse();
});

test('updating the name logs an activity without the password', function () {
    $user = User::factory()->create(['name' => 'Ana Souza']);

    $user->update(['name' => 'Ana Lima', 'password' => 'nova-senha-segura']);

    $activity = Activity::query()->forSubject($user)->forEvent('updated')->sole();

    expect($activity->attribute_changes->toArray())->toBe([
        'attributes' => ['name' => 'Ana Lima'],
        'old' => ['name' => 'Ana Souza'],
    ])
        ->and(json_encode($activity->getAttributes()))->not->toContain('password')
        ->and(json_encode($activity->getAttributes()))->not->toContain('remember_token');
});

test('changing only the password does not log an activity', function () {
    $user = User::factory()->create();

    $user->update(['password' => 'outra-senha-segura']);
    $user->forceFill(['remember_token' => 'novo-token'])->save();

    expect(Activity::query()->forSubject($user)->forEvent('updated')->exists())->toBeFalse();
});

test('the created activity never contains credentials', function () {
    $user = User::factory()->create();

    $changes = Activity::query()->forSubject($user)->forEvent('created')->sole()->attribute_changes['attributes'];

    expect($changes)->toHaveKeys(['name', 'email', 'is_active'])
        ->not->toHaveKey('password')
        ->not->toHaveKey('remember_token');
});

test('active scope excludes inactive users', function () {
    $active = User::factory()->create();
    User::factory()->create(['is_active' => false]);

    expect(User::active()->pluck('id')->all())->toBe([$active->id]);
});

test('is_active is cast to boolean', function () {
    expect(User::factory()->create()->fresh()->is_active)->toBeTrue();
});
