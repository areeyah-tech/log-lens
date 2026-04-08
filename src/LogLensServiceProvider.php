<?php

declare(strict_types=1);

namespace Areeyah\LogLens;

use Areeyah\LogLens\Providers\RouteServiceProvider;
use Areeyah\LogLens\Services\LogQueryService;
use Illuminate\Support\ServiceProvider;

class LogLensServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/log-lens.php', 'log-lens');

        // Use bind instead of singleton to prevent state accumulation
        $this->app->bind(LogQueryService::class, function () {
            return new LogQueryService();
        });

        // Register the route service provider
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'log-lens');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/log-lens.php' => config_path('log-lens.php'),
            ], 'log-lens-config');

            $this->publishes([
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'log-lens-migrations');

            $this->publishes([
                __DIR__ . '/../resources/assets' => public_path('vendor/log-lens'),
            ], 'log-lens-assets');

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/log-lens'),
            ], 'log-lens-views');

            // Register commands
            $this->commands([
                \Areeyah\LogLens\Console\Commands\ArchiveOldLogsCommand::class,
                \Areeyah\LogLens\Console\Commands\PurgeOldLogsCommand::class,
            ]);
        }
    }
}
