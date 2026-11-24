<?php

use Illuminate\Support\Facades\DB;

test('the default database connection in tests is pgsql', function () {
    expect(config('database.default'))->toBe('pgsql')
        ->and(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('testing');
});

test('the application locale is pt_BR', function () {
    expect(app()->getLocale())->toBe('pt_BR')
        ->and(config('app.fallback_locale'))->toBe('pt_BR');
});

test('the application timezone is America/Sao_Paulo', function () {
    expect(config('app.timezone'))->toBe('America/Sao_Paulo');
});
