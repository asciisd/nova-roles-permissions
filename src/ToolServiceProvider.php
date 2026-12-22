<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions;

use Asciisd\NovaRolesPermissions\Console\CreateCrudPermissionsCommand;
use Asciisd\NovaRolesPermissions\Http\Middleware\Authorize;
use Asciisd\NovaRolesPermissions\Http\Middleware\GuardNovaResourceWrites;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Nova\Http\Middleware\Authenticate;
use Laravel\Nova\Http\Middleware\Authorize as NovaAuthorize;
use Laravel\Nova\Nova;

class ToolServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nova-roles-permissions.php', 'nova-roles-permissions');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/nova-roles-permissions.php' => config_path('nova-roles-permissions.php'),
            ], 'nova-roles-permissions-config');

            $this->commands([CreateCrudPermissionsCommand::class]);
        }

        $this->app->booted(function (): void {
            $this->routes();
            $this->guardNovaResources();
        });
    }

    /**
     * Appended to Nova's API group once every provider has booted: Nova
     * builds the group in its own boot, which would replace an earlier push.
     * The group is resolved per request, so this also holds with cached
     * routes, and it runs after Nova has authenticated the user.
     */
    protected function guardNovaResources(): void
    {
        Route::pushMiddlewareToGroup('nova:api', GuardNovaResourceWrites::class);
    }

    protected function routes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware([...config('nova.api_middleware', ['nova']), Authorize::class])
            ->prefix('nova-vendor/nova-roles-permissions')
            ->group(__DIR__.'/../routes/api.php');

        // Nova registers no page route for a tool; without this the sidebar
        // link 404s. Nova's Authorize enforces `viewNova`, as on Nova's own
        // tool routes.
        Nova::router(['nova', Authenticate::class, NovaAuthorize::class], 'roles-permissions')
            ->group(__DIR__.'/../routes/inertia.php');
    }
}
