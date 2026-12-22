# Nova Roles & Permissions

[![Latest Version on Packagist](https://img.shields.io/packagist/v/asciisd/nova-roles-permissions.svg?style=flat-square)](https://packagist.org/packages/asciisd/nova-roles-permissions)
[![Total Downloads](https://img.shields.io/packagist/dt/asciisd/nova-roles-permissions.svg?style=flat-square)](https://packagist.org/packages/asciisd/nova-roles-permissions)
[![PHP Version](https://img.shields.io/packagist/dependency-v/asciisd/nova-roles-permissions/php.svg?style=flat-square)](https://packagist.org/packages/asciisd/nova-roles-permissions)
[![License](https://img.shields.io/packagist/l/asciisd/nova-roles-permissions.svg?style=flat-square)](https://packagist.org/packages/asciisd/nova-roles-permissions)

A Laravel Nova 5 tool for managing [spatie/laravel-permission](https://github.com/spatie/laravel-permission) roles, role permissions and role members from one page. It is generic: it never references an app model, and it defines no Gate ability, so access is denied until you define one.

## Screenshots

**Roles**: search, create and rename roles, and add or remove members.

![Roles tab](https://raw.githubusercontent.com/asciisd/nova-roles-permissions/main/art/roles.png)

**Role permissions**: tick permissions per group. Here `finance` can view and update invoices but not delete them.

![Editing a role's permissions](https://raw.githubusercontent.com/asciisd/nova-roles-permissions/main/art/role-permissions.png)

**Permissions**: add a single permission, or the full CRUD set for a model with a preview of the names.

![Permissions tab with the CRUD form](https://raw.githubusercontent.com/asciisd/nova-roles-permissions/main/art/crud-permissions.png)

## Requirements

- PHP ^8.2
- Laravel 11, 12 or 13
- Laravel Nova 5
- spatie/laravel-permission v6, v7 or v8 (already installed and migrated)

## Installation

```bash
composer require asciisd/nova-roles-permissions
php artisan vendor:publish --tag=nova-roles-permissions-config
```

The service provider is auto-discovered. Your user model must use Spatie's `HasRoles`.

## Register the tool

In `app/Providers/NovaServiceProvider.php`:

```php
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Http\Request;
use Laravel\Nova\Nova;

public function tools(): array
{
    return [
        (new NovaRolesPermissions)->canSee(
            fn (Request $request) => NovaRolesPermissions::authorizedFor(Nova::user($request))
        ),
    ];
}
```

The Gate ability (see [Authorization](#authorization)) always applies to the tool, its menu item, its page and its API. `canSee()` is optional and can only restrict further: a user must pass both. Plain `new NovaRolesPermissions` is enough when the Gate is all you need.

Resolve the user with `Nova::user($request)`: Nova boots tools before it sets the default guard, so `$request->user()` can be empty there. The package itself resolves the user from its `guard`, which defaults to Nova's guard (`nova.guard`), so it sees the same user at boot, in the menu and in the API.

The tool adds its own sidebar entry when your app uses Nova's default menu. If you build a custom main menu (`Nova::mainMenu()`), add the section yourself:

```php
(new NovaRolesPermissions)->menu($request)
```

The page lives at `/roles-permissions` inside Nova.

## Authorization

The tool, its menu item and every API route check one Gate ability, `manageRolesAndPermissions` by default (`ability` in the config). Define it in a service provider. Without a definition everyone is denied.

```php
use Illuminate\Support\Facades\Gate;

Gate::define('manageRolesAndPermissions', fn ($user) => $user->hasRole('super-admin'));
```

> **Security note.** Anyone who can open this tool can assign any role to any user, including themselves, and can edit what every role may do. Grant the ability only to your top-level role.
>
> - Prefer a role-based Gate (`hasRole('super-admin')`) over a permission-based one, and list that role in `system_roles` so it cannot be renamed or deleted (or in `locked_roles` to make it fully read-only).
> - The package refuses changes that would remove your own access: a permission sync, a rename or a member removal after which you would no longer pass the Gate is rolled back with a 422 ("This change would remove your own access to roles and permissions."). You also cannot remove yourself from a role.

### Nova's own resource endpoints

If your app also registers Nova resources for users, roles or permissions, Nova's API can write roles without passing this tool: `POST /nova-api/users/{id}/attach/roles` attaches a role, and a resource with no policy (or a policy without `attachAnyRole` / `attachRole`) allows it for every signed-in Nova user.

The package closes that path. Every write request to Nova's API (anything but `GET`/`HEAD`/`OPTIONS`) that names a role or permission resource needs the same ability as the tool, on top of whatever the resource's policy allows. That covers attach, detach and pivot updates from either side of the relation, and create, update, delete, restore and actions on the role and permission resources. A resource is matched by its model: Spatie's role or permission class, or any model stored in one of Spatie's tables. The names are read from both the URL and the input, and the relation in `viaRelationship` is checked too, so a write cannot reach a role relation under another resource's name. Tables are compared by name, with and without the connection's prefix, on every connection, so a resource over an unrelated table that is also called `roles` needs the ability as well.

Roles or permissions edited on another resource's own form with Nova's `Tag` field are covered as well: a create or update that would change them needs the ability, and one that posts the current values back does not. If the roles change while such a form is being saved, the save is refused with a 403 instead of undoing that change.

Not covered:

- Other fields and actions that write roles themselves: a select or checkbox group filled with `fillUsing`, a third-party roles field, a `Repeater` over a pivot model, or an action on your user resource that assigns roles. Guard those with `canSee()`, `canRun()` or a policy.
- Taking over the account of someone who holds the ability. A user resource with no `update` policy lets any Nova user change that person's email or password, and Nova's `Impersonatable` trait allows impersonating anyone by default. Add a user policy, and make `canBeImpersonated()` return `false` for those accounts.
- Deleting a user, which also removes that user's roles. Add a `delete` policy.
- Routes outside Nova.

Set `guard_nova_resources` to `false` to turn the check off.

## Configuration

`config/nova-roles-permissions.php`:

| Key | Default | Description |
| --- | --- | --- |
| `guard` | `null` | Spatie guard to manage and to resolve the user from. `null` uses Nova's guard (`nova.guard`), then `auth.defaults.guard`. |
| `user_model` | `null` | Model listed as role members (must use `HasRoles`). `null` uses the guard's provider model; an exception names this key when neither resolves. |
| `user_title` | `'name'` | Attribute shown as a member's title. `email` is the subtitle when present. Members and candidates are sorted by it in SQL, so it must be a real column, not an accessor. |
| `ability` | `'manageRolesAndPermissions'` | Gate ability that authorizes the tool. |
| `guard_nova_resources` | `true` | Hold writes to role and permission resources through Nova's own API (attach, detach, create, update, delete, actions) to the same ability. See [Nova's own resource endpoints](#novas-own-resource-endpoints). |
| `system_roles` | `[]` | Role names that cannot be renamed or deleted. Permissions and members stay editable. |
| `locked_roles` | `[]` | Role names shown read-only: no rename, delete, permission or member changes. |
| `restricted_permissions` | `[]` | Permission names or `prefix*` patterns that require a confirm step before being granted. |
| `permission_name_pattern` | `/^[a-z][A-Za-z0-9.\-_]*$/` | Validation pattern for new permission names. |
| `grouper` | `DefaultPermissionGrouper::class` | Class implementing `PermissionGrouper`. |
| `generate_command` | `null` | Artisan command name. When set, the Permissions tab shows a "Run <command>" button. |
| `member_scope` | `null` | Invokable class `(Builder $query): void` limiting who can be added to a role. The roles page lists every user this query returns as a candidate, so use it (or a dedicated admin `user_model`) when your user table is large. |
| `menu` | `['label' => 'Roles & Permissions', 'icon' => 'shield-check']` | Sidebar entry. |

### System vs. locked roles

A system role keeps its name (your code depends on it) but stays editable otherwise. A locked role is fully read-only in the UI and the API.

### Generate command

Set `generate_command` to an Artisan command that syncs your permissions (for example `permissions:generate`). The Permissions tab then offers a run button, and the command output is returned to the page. The command runs without arguments or options.

`POST permissions/generate` answers:

| Status | Body | When |
| --- | --- | --- |
| 200 | `{output}` | The command exited with 0. |
| 422 | `{message, output}` | The command exited non-zero or threw (a thrown exception is also reported to your exception handler). |
| 404 | | `generate_command` is not configured. |
| 403 | | The user fails the Gate. |

## Permission grouping

Permissions are listed by module, group and label. The default grouper takes the first word of the name as the label and the rest as the group: `manage-invoices` is "Manage" under "Invoices", and `viewAnyInvoice` is "View Any" under "Invoice". A non-empty `group` attribute on the permission wins.

To change this, implement the contract and register it in `grouper`:

```php
use Asciisd\NovaRolesPermissions\Contracts\PermissionGrouper;
use Asciisd\NovaRolesPermissions\Support\PermissionGroup;
use Illuminate\Database\Eloquent\Model;

class DottedPermissionGrouper implements PermissionGrouper
{
    public function group(Model $permission): PermissionGroup
    {
        [$module, $group, $label] = array_pad(explode('.', $permission->name, 3), 3, 'General');

        return new PermissionGroup(ucfirst($module), ucfirst($group), ucfirst($label));
    }
}
```

## CRUD permissions per model

Per-model permissions are named `{ability}{ModelBasename}`, for example `viewAnyInvoice` or `deleteInvoice`, matching Laravel policy method names. Configure them under `crud`:

| Key | Default | Description |
| --- | --- | --- |
| `crud.abilities` | `viewAny`, `view`, `create`, `update`, `delete`, `restore`, `forceDelete` | Abilities created for each model. |
| `crud.models` | `[]` | Model classes offered for CRUD permissions. |
| `crud.discover` | `null` | Also offer every concrete Eloquent model in a directory: `['path' => app_path('Models'), 'namespace' => 'App\\Models\\']`. |

A partial `crud` block (for example only `models`) falls back to the default abilities.

When at least one model is offered, the Permissions tab shows "Add CRUD permissions for a model": pick a model (the label shows how many of its permissions are missing), check the preview and save. Existing permissions are skipped. `POST permissions/crud` with `{model}` does the same and answers 201 `{created, skipped}`, 422 when the model is not offered and 403 when the Gate fails.

From the command line:

```bash
php artisan nova-roles-permissions:crud Invoice Customer
php artisan nova-roles-permissions:crud --all
```

The command refuses a basename shared by two offered models (also with `--all`), because both would map to the same permission names.

Use `CrudPermissions::name()` in your own code, for example in a Nova base resource, so the names never drift:

```php
namespace App\Nova;

use Asciisd\NovaRolesPermissions\Support\CrudPermissions;
use Illuminate\Http\Request;
use Laravel\Nova\Resource as NovaResource;

abstract class Resource extends NovaResource
{
    public static function authorizedToViewAny(Request $request): bool
    {
        return $request->user()?->can(CrudPermissions::name('viewAny', static::$model)) ?? false;
    }
}
```

`CrudPermissions::namesFor($model)` returns every name for a model. With the default grouper these permissions group by model: `viewAnyInvoice` is "View Any" under "Invoice".

## Events

Each successful change dispatches an event from `Asciisd\NovaRolesPermissions\Events`. `$actor` is the signed-in `Authenticatable`.

| Event | Properties |
| --- | --- |
| `RoleCreated` | `actor`, `role` |
| `RoleRenamed` | `actor`, `role`, `from` (previous name) |
| `RoleDeleted` | `actor`, `name` |
| `RolePermissionsSynced` | `actor`, `role`, `added` (names), `removed` (names) |
| `RoleMemberAdded` | `actor`, `role`, `user` |
| `RoleMemberRemoved` | `actor`, `role`, `user` |
| `PermissionCreated` | `actor`, `permission` |
| `PermissionsGenerated` | `actor`, `output` |

Example audit listener:

```php
use Asciisd\NovaRolesPermissions\Events\RolePermissionsSynced;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

Event::listen(function (RolePermissionsSynced $event): void {
    Log::info('Role permissions changed', [
        'actor' => $event->actor->getAuthIdentifier(),
        'role' => $event->role->name,
        'added' => $event->added,
        'removed' => $event->removed,
    ]);
});
```

## HTTP API

Routes live under `/nova-vendor/nova-roles-permissions`, behind Nova's API middleware and the same Gate check.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `roles` | List roles |
| POST | `roles` | Create a role |
| PUT | `roles/{role}` | Rename a role |
| DELETE | `roles/{role}` | Delete a role |
| PUT | `roles/{role}/permissions` | Sync a role's permissions |
| POST | `roles/{role}/members` | Add a member |
| DELETE | `roles/{role}/members/{user}` | Remove a member |
| GET | `permissions` | List grouped permissions |
| POST | `permissions` | Create a permission |
| POST | `permissions/crud` | Create the CRUD permissions for an offered model |
| POST | `permissions/generate` | Run `generate_command` |

### Limitations

- User keys must be integers: the member routes only match numeric ids and `user_id` is validated as an integer. UUID or ULID user keys are not supported.
- The optional "Group" field for new permissions is shown only when your permissions table has a `group` column.

## Building assets

The compiled bundle in `dist/` is committed, because Nova loads it at runtime in consuming apps. After changing anything in `resources/js`:

```bash
npm install && npm run build
```

Commit the updated `dist/`.

## Testing

```bash
vendor/bin/pest
npm test
```

## License

MIT
