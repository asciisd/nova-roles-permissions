<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Controllers;

use Asciisd\NovaRolesPermissions\Events\PermissionCreated;
use Asciisd\NovaRolesPermissions\Http\Requests\StorePermissionRequest;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\PermissionCatalog;
use Asciisd\NovaRolesPermissions\Support\PermissionSchema;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\PermissionRegistrar;

class PermissionController
{
    public function index(): JsonResponse
    {
        $command = NovaRolesPermissions::config('generate_command');

        return response()->json([
            'groups' => PermissionCatalog::groups(),
            'generate_command' => is_string($command) ? $command : null,
            'supports_group' => PermissionSchema::supportsGroup(),
        ]);
    }

    public function store(StorePermissionRequest $request, PermissionRegistrar $registrar): JsonResponse
    {
        $attributes = [
            'name' => $request->string('name')->toString(),
            'guard_name' => NovaRolesPermissions::guard(),
        ];

        if ($request->filled('group') && PermissionSchema::supportsGroup()) {
            $attributes['group'] = $request->string('group')->toString();
        }

        $permissionClass = NovaRolesPermissions::permissionClass();
        $permission = (new $permissionClass)->forceFill($attributes);
        $permission->save();

        $registrar->forgetCachedPermissions();
        PermissionCreated::dispatch($request->user(NovaRolesPermissions::guard()), $permission);

        return response()->json(['name' => $permission->getAttribute('name')], 201);
    }
}
