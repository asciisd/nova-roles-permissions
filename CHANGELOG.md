# Changelog

## 1.2.0 - 2026-12-22

### Security

- Roles could be attached without the tool's ability through Nova's own resource API (`POST /nova-api/{resource}/{id}/attach/{relatedResource}` and the related detach, create, update, delete and action routes) in apps that register Nova resources for users, roles or permissions without attach policies. Every write to Nova's API that names a role or permission resource now needs the tool's ability as well. So does a create or update that changes roles or permissions with Nova's `Tag` field. Upgrade if your app has such resources.

### Added

- `guard_nova_resources` config key (default `true`) to turn that check off.

### Upgrading

- A user who changed roles through a Nova resource without holding the tool's ability now gets a 403. Grant the ability, or set `guard_nova_resources` to `false` if your policies already cover it.
- This check does not stop a Nova user from taking over the account of someone who holds the ability. Add a policy to your user resource: see [Nova's own resource endpoints](README.md#novas-own-resource-endpoints).
- If you published the config file, add `'guard_nova_resources' => true`. Without the key the check is on.

## 1.1.2 - 2026-12-21

### Added

- Support for Spatie laravel-permission v8 (test suite run against Laravel 13 + Spatie 8.6).

## 1.1.1 - 2026-12-10

### Changed

- README screenshots of the Roles tab, the role permission editor and the CRUD form.

## 1.1.0 - 2026-12-10

### Added

- Per-model CRUD permissions named `{ability}{ModelBasename}`, configured under `crud` (`abilities`, `models`, `discover`).
- "Add CRUD permissions for a model" form on the Permissions tab and the `POST permissions/crud` endpoint.
- `nova-roles-permissions:crud` Artisan command.
- `CrudPermissions` helper (`abilities()`, `name()`, `namesFor()`) for host apps.

## 1.0.0 - 2026-12-09

### Added

- Nova 5 tool to manage Spatie roles, role permissions and role members.
- Deny-by-default Gate authorization (`manageRolesAndPermissions`), configurable.
- System roles, locked roles and restricted permissions.
- Pluggable permission grouping via the `PermissionGrouper` contract.
- Optional permission generate command button.
- Events for every change (roles, permissions, members, generation).
- Refuses permission syncs, renames and member removals that would remove the actor's own access (rolled back, 422).
- The guard defaults to Nova's guard (`nova.guard`), then `auth.defaults.guard`.
- Support for Laravel 11, 12 and 13 and Spatie laravel-permission v6 and v7 (test suite run against Laravel 11 + Spatie 6.2/6.25, Laravel 12 + Spatie 6.25/7.4 and Laravel 13 + Spatie 6.25/7.4).
