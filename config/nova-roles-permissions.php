<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Support\DefaultPermissionGrouper;

return [

    /*
    |--------------------------------------------------------------------------
    | Guard
    |--------------------------------------------------------------------------
    |
    | The Spatie guard whose roles and permissions this tool manages. The
    | signed-in user is also resolved from this guard. `null` falls back to
    | Nova's guard (`nova.guard`), then `auth.defaults.guard`, at runtime.
    |
    */

    'guard' => null,

    /*
    |--------------------------------------------------------------------------
    | User model
    |--------------------------------------------------------------------------
    |
    | The model listed as role members; it must use Spatie's `HasRoles`.
    | `null` resolves the model from the guard's auth provider at runtime.
    |
    */

    'user_model' => null,

    /*
    | Attribute shown for a member. `email` is shown as subtitle when present.
    */

    'user_title' => 'name',

    /*
    |--------------------------------------------------------------------------
    | Gate ability
    |--------------------------------------------------------------------------
    |
    | The ability that authorizes the page, the API and the menu item. This
    | package never defines it: until your app does, everyone is denied.
    |
    */

    'ability' => 'manageRolesAndPermissions',

    /*
    |--------------------------------------------------------------------------
    | Guard Nova's own resource endpoints
    |--------------------------------------------------------------------------
    |
    | Nova resources over your user, role or permission models write roles
    | through Nova's API (attach, detach, create, update, delete, actions),
    | not through this tool. When true, every such write that names a role
    | or permission resource also needs the ability above, whatever the
    | resource's policy allows. Turn it off only if your policies already
    | cover `attachAnyRole`, `attachRole`, `detachRole` and the like.
    |
    */

    'guard_nova_resources' => true,

    /*
    | Role names that cannot be renamed or deleted (your code depends on
    | them). Their permissions and members stay editable.
    */

    'system_roles' => [],

    /*
    | Role names shown read-only: no rename, delete, permission or member
    | changes.
    */

    'locked_roles' => [],

    /*
    | Permission names (or `prefix*` patterns) that show a confirm step before
    | being granted.
    */

    'restricted_permissions' => [],

    /*
    | Validation pattern for newly created permission names.
    */

    'permission_name_pattern' => '/^[a-z][A-Za-z0-9.\-_]*$/',

    /*
    | Per-model CRUD permissions (`{ability}{ModelBasename}`, for example
    | `deleteInvoice`). `models` lists the model classes offered; `discover`
    | optionally also offers every concrete Eloquent model found in a
    | directory: ['path' => app_path('Models'), 'namespace' => '<root namespace>\\Models\\'].
    */

    'crud' => [
        'abilities' => ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'forceDelete'],
        'models' => [],
        'discover' => null,
    ],

    /*
    | Class implementing `Asciisd\NovaRolesPermissions\Contracts\PermissionGrouper`.
    */

    'grouper' => DefaultPermissionGrouper::class,

    /*
    | Artisan command name. When set, the Permissions tab shows a
    | "Run <command>" button.
    */

    'generate_command' => null,

    /*
    | Optional invokable class `(Builder $query): void` limiting who can be
    | added to a role (for example: active users only).
    */

    'member_scope' => null,

    /*
    | Sidebar entry (only used by apps relying on Nova's default menu).
    */

    'menu' => [
        'label' => 'Roles & Permissions',
        'icon' => 'shield-check',
    ],

];
