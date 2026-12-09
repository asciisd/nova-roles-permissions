<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions;

use Illuminate\Database\Eloquent\Builder;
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
     * Users that may be assigned to roles: the user model, narrowed by the
     * configured `member_scope` invokable when there is one.
     *
     * @return Builder<Model>
     */
    public static function memberQuery(): Builder
    {
        $userModel = static::userModel();

        return $userModel::query()->when(
            static::config('member_scope'),
            static fn (Builder $query, string $scope) => app($scope)($query),
        );
    }

    /**
     * How a user is presented in member lists.
     *
     * @return array{id: mixed, title: mixed, subtitle: mixed}
     */
    public static function memberSummary(Model $user): array
    {
        return [
            'id' => $user->getKey(),
            'title' => $user->getAttribute((string) static::config('user_title', 'name')),
            'subtitle' => $user->getAttribute('email'),
        ];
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
