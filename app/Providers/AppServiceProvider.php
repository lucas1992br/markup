<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use TallStackUi\Facades\TallStackUi;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureTallStackUi();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Central visual customization of TallStackUI components.
     *
     * Component styles must be adjusted only here, never screen by screen.
     * Brand colors (primary palette) live in the `@theme` block of resources/css/app.css.
     */
    protected function configureTallStackUi(): void
    {
        TallStackUi::customize()
            ->button()
            ->block('wrapper.class')
            ->replace('transition-all duration-200', 'font-medium transition-all duration-200');

        TallStackUi::customize()
            ->card()
            ->block('wrapper.second')
            ->append('ring-1 ring-gray-200/60 dark:ring-dark-600/50');
    }
}
