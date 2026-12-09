# Nova Roles & Permissions

A Laravel Nova 5 tool for managing [spatie/laravel-permission](https://github.com/spatie/laravel-permission) roles, role permissions and role members from one page. It is generic: it never references an app model, and it defines no Gate ability, so access is denied until you define one.

## Requirements

- PHP ^8.2
- Laravel 11, 12 or 13
- Laravel Nova 5
- spatie/laravel-permission v6 or v7 (already installed and migrated)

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

Resolve the user with `Nova::user($request)`: Nova boots tools before it sets the default guard, so `$request->user()` can be empty there.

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

## Configuration

`config/nova-roles-permissions.php`:

| Key | Default | Description |
| --- | --- | --- |
| `guard` | `null` | Spatie guard to manage and to resolve the user from. `null` uses `auth.defaults.guard`. |
| `user_model` | `null` | Model listed as role members (must use `HasRoles`). `null` uses the guard's provider model. |
| `user_title` | `'name'` | Attribute shown as a member's title. `email` is the subtitle when present. |
| `ability` | `'manageRolesAndPermissions'` | Gate ability that authorizes the tool. |
| `system_roles` | `[]` | Role names that cannot be renamed or deleted. Permissions and members stay editable. |
| `locked_roles` | `[]` | Role names shown read-only: no rename, delete, permission or member changes. |
| `restricted_permissions` | `[]` | Permission names or `prefix*` patterns that require a confirm step before being granted. |
| `permission_name_pattern` | `/^[a-z][A-Za-z0-9.\-_]*$/` | Validation pattern for new permission names. |
| `grouper` | `DefaultPermissionGrouper::class` | Class implementing `PermissionGrouper`. |
| `generate_command` | `null` | Artisan command name. When set, the Permissions tab shows a "Run <command>" button. |
| `member_scope` | `null` | Invokable class `(Builder $query): void` limiting who can be added to a role. |
| `menu` | `['label' => 'Roles & Permissions', 'icon' => 'shield-check']` | Sidebar entry. |

### System vs. locked roles

A system role keeps its name (your code depends on it) but stays editable otherwise. A locked role is fully read-only in the UI and the API.

### Generate command

Set `generate_command` to an Artisan command that syncs your permissions (for example `permissions:generate`). The Permissions tab then offers a run button, and the command output is returned to the page.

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
| POST | `permissions/generate` | Run `generate_command` |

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
