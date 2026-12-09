<?php

declare(strict_types=1);

namespace Tests;

use Asciisd\NovaRolesPermissions\ToolServiceProvider;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Laravel\Nova\Nova;
use Laravel\Nova\NovaCoreServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\PermissionServiceProvider;
use Tests\Fixtures\User;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        // Let Nova's own `viewNova` check pass so every 403 a test sees comes
        // from this package's authorization, not from Nova's.
        Nova::auth(static fn (): bool => true);
    }

    protected function tearDown(): void
    {
        Nova::$authUsing = null;

        parent::tearDown();
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            InertiaServiceProvider::class,
            NovaCoreServiceProvider::class,
            PermissionServiceProvider::class,
            ToolServiceProvider::class,
        ];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.defaults.guard', 'web');
        $app['config']->set('auth.guards.web', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('auth.providers.users', ['driver' => 'eloquent', 'model' => User::class]);
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        (include __DIR__.'/../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    }

    protected function createUser(string $name = 'Jane'): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => strtolower($name).'-'.uniqid().'@example.com',
        ]);
    }

    /**
     * Grant the package's Gate ability using the given callback.
     */
    protected function defineAbility(Closure $callback): void
    {
        Gate::define('manageRolesAndPermissions', $callback);
    }
}
