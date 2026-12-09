<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Controllers;

use Asciisd\NovaRolesPermissions\Events\PermissionCreated;
use Asciisd\NovaRolesPermissions\Http\Requests\StoreCrudPermissionsRequest;
use Asciisd\NovaRolesPermissions\Http\Requests\StorePermissionRequest;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\CrudPermissions;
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
            'crud' => [
                'abilities' => CrudPermissions::abilities(),
                'models' => $this->crudModels(),
            ],
        ]);
    }

    public function storeCrud(StoreCrudPermissionsRequest $request): JsonResponse
    {
        $model = $request->string('model')->toString();
        $result = CrudPermissions::create($model);

        $permissionClass = NovaRolesPermissions::permissionClass();
        $actor = $request->user(NovaRolesPermissions::guard());

        $permissionClass::query()
            ->where('guard_name', NovaRolesPermissions::guard())
            ->whereIn('name', $result['created'])
            ->get()
            ->each(static fn ($permission) => PermissionCreated::dispatch($actor, $permission));

        return response()->json($result, 201);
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

    /**
     * @return array<int, array{class: string, name: string, missing: int}>
     */
    private function crudModels(): array
    {
        $permissionClass = NovaRolesPermissions::permissionClass();
        $existing = $permissionClass::query()
            ->where('guard_name', NovaRolesPermissions::guard())
            ->pluck('name')
            ->all();

        return array_map(static fn (string $class): array => [
            'class' => $class,
            'name' => class_basename($class),
            'missing' => count(array_diff(CrudPermissions::namesFor($class), $existing)),
        ], CrudPermissions::models());
    }
}
