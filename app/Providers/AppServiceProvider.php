<?php

namespace App\Providers;

use App\Imports\Fixture\FixtureImporter;
use App\Imports\ImporterRegistry;
use App\Imports\MercadoLivre\MercadoLivreOrderImporter;
use App\Imports\Shopee\ShopeeOrderImporter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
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
        $this->registerImporters();
    }

    /**
     * Register the marketplace spreadsheet importers. The fixture importer (internal columns) is
     * only available while running the test suite, registered first so it reads the spreadsheets of
     * every marketplace there; elsewhere each marketplace uses its real importer.
     */
    protected function registerImporters(): void
    {
        $this->app->singleton(ImporterRegistry::class, function (Application $app): ImporterRegistry {
            $registry = new ImporterRegistry;

            if ($app->runningUnitTests()) {
                $registry->register($app->make(FixtureImporter::class));
            }

            $registry->register($app->make(MercadoLivreOrderImporter::class));
            $registry->register($app->make(ShopeeOrderImporter::class));

            return $registry;
        });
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

        $this->collapseSidebarBelowLargeScreens();
    }

    /**
     * Move the layout breakpoint from `md` (768px) to `lg` (1024px): below 1024px the
     * sidebar collapses into the mobile drawer opened by the header button.
     */
    protected function collapseSidebarBelowLargeScreens(): void
    {
        TallStackUi::customize()
            ->layout()
            ->block([
                'wrapper.second.expanded' => 'lg:pl-72',
                'wrapper.second.collapsed' => 'lg:pl-22',
                'main' => 'mx-auto w-full max-w-full p-4 sm:p-6 lg:p-10',
            ]);

        TallStackUi::customize()
            ->layout('header')
            ->block([
                'button.class' => 'lg:hidden cursor-pointer',
                'collapse.class' => 'hidden lg:block cursor-pointer',
            ]);

        TallStackUi::customize()
            ->sideBar()
            ->block([
                'mobile.wrapper.first' => 'relative z-50 lg:hidden',
                'desktop.wrapper.first.base' => 'hidden lg:fixed lg:inset-y-0 lg:z-40 lg:flex lg:flex-col',
                'desktop.wrapper.first.size' => 'lg:w-72',
            ]);
    }
}
