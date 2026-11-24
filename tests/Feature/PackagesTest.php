<?php

use App\Providers\FortifyServiceProvider;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Fortify;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

test('approved package classes are available', function (string $class) {
    expect(class_exists($class))->toBeTrue();
})->with([
    Role::class,
    Activity::class,
    Reader::class,
    Fortify::class,
]);

test('fortify service provider is registered', function () {
    expect(app()->getProviders(FortifyServiceProvider::class))->not->toBeEmpty();
});

test('package configs are published', function (string $configKey) {
    expect(config($configKey))->toBeArray()->not->toBeEmpty();
})->with(['permission', 'activitylog', 'fortify']);

test('package tables are migrated', function (string $table) {
    expect(Schema::hasTable($table))->toBeTrue();
})->with([
    'roles',
    'permissions',
    'model_has_roles',
    'model_has_permissions',
    'role_has_permissions',
    'activity_log',
]);
