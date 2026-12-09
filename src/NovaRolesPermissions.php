<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Nova;
use Laravel\Nova\Tool;
use Spatie\Permission\PermissionRegistrar;

class NovaRolesPermissions extends Tool
{
    /**
     * The one authorization rule, shared by authorize(), the menu, the page
     * route, the API middleware and every form request. Deny by default: the
     * package never defines the ability, so an app that does not define it
     * denies everyone.
     */
    public static function authorizedFor(mixed $user): bool
    {
        return $user !== null
            && Gate::forUser($user)->allows((string) static::config('ability', 'manageRolesAndPermissions'));
    }

    /**
     * The guard whose roles and permissions are managed and whose user is
     * checked.
     */
    public static function guard(): string
    {
        return (string) (static::config('guard') ?? config('auth.defaults.guard'));
    }

    /**
     * The model listed as role members.
     *
     * @return class-string<Model>
     */
    public static function userModel(): string
    {
        $provider = config('auth.guards.'.static::guard().'.provider');

        return static::config('user_model') ?? config("auth.providers.{$provider}.model");
    }

    /**
     * @return class-string
     */
    public static function roleClass(): string
    {
        return app(PermissionRegistrar::class)->getRoleClass();
    }

    /**
     * @return class-string
     */
    public static function permissionClass(): string
    {
        return app(PermissionRegistrar::class)->getPermissionClass();
    }

    /**
     * Read a value from this package's config file.
     */
    public static function config(string $key, mixed $default = null): mixed
    {
        return config("nova-roles-permissions.{$key}", $default);
    }

    public function authorize(Request $request): bool
    {
        return static::authorizedFor($request->user(static::guard()));
    }

    public function menu(Request $request): MenuSection
    {
        /** @var array{label?: string, icon?: string} $menu */
        $menu = static::config('menu', []);

        return MenuSection::make($menu['label'] ?? 'Roles & Permissions')
            ->path('/roles-permissions')
            ->icon($menu['icon'] ?? 'shield-check')
            ->canSee(fn (Request $request): bool => $this->authorize($request));
    }

    public function boot(): void
    {
        Nova::script('nova-roles-permissions', __DIR__.'/../dist/js/tool.js');

        // Nova's asset response fails on a missing file, and Vite only emits
        // the CSS when a component contributes styles.
        if (file_exists(__DIR__.'/../dist/js/tool.css')) {
            Nova::style('nova-roles-permissions', __DIR__.'/../dist/js/tool.css');
        }
    }
}
