<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Controllers;

use Asciisd\NovaRolesPermissions\Events\RolePermissionsSynced;
use Asciisd\NovaRolesPermissions\Http\Concerns\KeepsOwnAccess;
use Asciisd\NovaRolesPermissions\Http\Concerns\ResolvesRole;
use Asciisd\NovaRolesPermissions\Http\Requests\SyncRolePermissionsRequest;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionController
{
    use KeepsOwnAccess;
    use ResolvesRole;

    public function update(SyncRolePermissionsRequest $request, int $role, PermissionRegistrar $registrar): JsonResponse
    {
        $editable = $this->editableRole($role);
        /** @var array<int, string> $before */
        $before = $editable->permissions()->pluck('name')->all();
        /** @var array<int, string> $after */
        $after = array_values(array_unique($request->input('permissions')));

        $this->keepingOwnAccess($request, static fn () => $editable->syncPermissions($after));

        $registrar->forgetCachedPermissions();
        RolePermissionsSynced::dispatch(
            $request->user(NovaRolesPermissions::guard()),
            $editable,
            array_values(array_diff($after, $before)),
            array_values(array_diff($before, $after)),
        );

        return response()->json(['permissions' => $after]);
    }
}
