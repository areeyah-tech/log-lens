<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Areeyah\LogLens\Http\Controllers\LogController;
use Areeyah\LogLens\Http\Controllers\DashboardController;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->routes(function () {
            $this->mapApiRoutes();
            $this->mapWebRoutes();
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        // General API rate limit: 60 requests per minute
        RateLimiter::for('log-lens-api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Stricter limit for export operations: 10 per minute
        RateLimiter::for('log-lens-export', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        // Search endpoint: 30 per minute
        RateLimiter::for('log-lens-search', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        // Bulk operations: 5 per minute
        RateLimiter::for('log-lens-bulk', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });
    }

    /**
     * Define the API routes.
     */
    protected function mapApiRoutes(): void
    {
        $prefix = config('log-lens.api.route_prefix', 'log-lens');
        $middleware = config('log-lens.api.middleware', ['api']);

        Route::prefix($prefix)
            ->middleware(array_merge($middleware, ['throttle:log-lens-api']))
            ->group(function () {
                
                // Log Query Endpoints
                Route::get('/logs', [LogController::class, 'index']);
                
                // Bulk operations with stricter rate limit
                Route::post('/logs/bulk/resolve', [LogController::class, 'bulkResolve'])
                    ->middleware('throttle:log-lens-bulk');
                
                // Search Endpoints with search rate limit
                Route::post('/search', [LogController::class, 'search'])
                    ->middleware('throttle:log-lens-search');
                
                // Context Filter Endpoints
                Route::get('/contexts/{key}/values', [LogController::class, 'contextValues']);
                
                // Resolution Endpoints
                Route::post('/logs/{uuid}/resolve', [LogController::class, 'resolve']);
                Route::post('/logs/{uuid}/unresolve', [LogController::class, 'unresolve']);
                
                // Single Log Endpoint
                Route::get('/logs/{uuid}', [LogController::class, 'show']);
                
                // Aggregation Endpoints
                Route::get('/aggregate/level', [LogController::class, 'aggregateByLevel']);
                Route::get('/aggregate/trace', [LogController::class, 'aggregateByTrace']);
                Route::get('/aggregate/context/{key}', [LogController::class, 'aggregateByContext']);
                
                // Export Endpoints with export rate limit
                Route::post('/export', [LogController::class, 'export'])
                    ->middleware('throttle:log-lens-export');
                
                // Statistics Endpoints
                Route::get('/stats/summary', [LogController::class, 'summaryStats']);
            });
    }

    /**
     * Define the Web routes.
     */
    protected function mapWebRoutes(): void
    {
        $prefix = config('log-lens.web.route_prefix', 'log-lens');
        $middleware = config('log-lens.web.middleware', ['web']);

        Route::prefix($prefix)
            ->middleware($middleware)
            ->group(function () {
                Route::get('/', [DashboardController::class, 'index'])->name('log-lens.dashboard');
            });
    }
}
