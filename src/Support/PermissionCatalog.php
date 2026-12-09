<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

use Asciisd\NovaRolesPermissions\Contracts\PermissionGrouper;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Database\Eloquent\Model;

final class PermissionCatalog
{
    /**
     * Permissions of the managed guard, grouped by the configured grouper.
     * `key` is `{module}/{group}`.
     *
     * @return array<int, array{key: string, module: string, group: string, label: string, permissions: array<int, array{name: string, label: string, restricted: bool, roles_count: int}>}>
     */
    public static function groups(): array
    {
        /** @var PermissionGrouper $grouper */
        $grouper = app(NovaRolesPermissions::config('grouper'));
        $permissionClass = NovaRolesPermissions::permissionClass();

        /** @var array<string, array{key: string, module: string, group: string, label: string, permissions: array<int, array{name: string, label: string, restricted: bool, roles_count: int}>}> $groups */
        $groups = [];

        /** @var Model $permission */
        foreach ($permissionClass::query()
            ->where('guard_name', NovaRolesPermissions::guard())
            ->withCount('roles')
            ->orderBy('id')
            ->get() as $permission) {
            $placement = $grouper->group($permission);
            $key = "{$placement->module}/{$placement->group}";

            $groups[$key] ??= [
                'key' => $key,
                'module' => $placement->module,
                'group' => $placement->group,
                'label' => $placement->group,
                'permissions' => [],
            ];

            $name = (string) $permission->getAttribute('name');

            $groups[$key]['permissions'][] = [
                'name' => $name,
                'label' => $placement->label,
                'restricted' => RestrictedPermissions::matches($name),
                'roles_count' => (int) $permission->getAttribute('roles_count'),
            ];
        }

        $sorted = array_values($groups);

        usort($sorted, fn (array $a, array $b): int => [$a['module'], $a['label']] <=> [$b['module'], $b['label']]);

        return $sorted;
    }
}
