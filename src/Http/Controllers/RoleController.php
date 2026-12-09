<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Controllers;

use Asciisd\NovaRolesPermissions\Events\RoleCreated;
use Asciisd\NovaRolesPermissions\Events\RoleDeleted;
use Asciisd\NovaRolesPermissions\Events\RoleRenamed;
use Asciisd\NovaRolesPermissions\Http\Concerns\KeepsOwnAccess;
use Asciisd\NovaRolesPermissions\Http\Concerns\ResolvesRole;
use Asciisd\NovaRolesPermissions\Http\Requests\StoreRoleRequest;
use Asciisd\NovaRolesPermissions\Http\Requests\UpdateRoleRequest;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RoleController
{
    use KeepsOwnAccess;
    use ResolvesRole;

    public function index(): JsonResponse
    {
        $userModel = NovaRolesPermissions::userModel();
        $titleAttribute = (string) NovaRolesPermissions::config('user_title', 'name');

        $summary = NovaRolesPermissions::memberSummary(...);

        // Users load their roles rather than roles loading users: Spatie picks
        // the users() model from the row's guard, which an eager load lacks.
        // Only users holding a role on the managed guard are loaded.
        $guard = NovaRolesPermissions::guard();
        $users = $userModel::query()
            ->whereHas('roles', static fn (Builder $query) => $query->where('guard_name', $guard))
            ->with('roles:id')
            ->orderBy($titleAttribute)
            ->get();

        $roles = NovaRolesPermissions::roleClass()::query()
            ->where('guard_name', $guard)
            ->with('permissions:id,name')
            ->orderBy('name')
            ->get()
            ->map(static fn (Model $role): array => [
                'id' => $role->getKey(),
                'name' => $role->getAttribute('name'),
                'is_system' => in_array($role->getAttribute('name'), NovaRolesPermissions::config('system_roles', []), true),
                'is_locked' => in_array($role->getAttribute('name'), NovaRolesPermissions::config('locked_roles', []), true),
                'permissions' => $role->getRelation('permissions')->pluck('name')->all(),
                'members' => $users
                    ->filter(static fn (Model $user): bool => $user->getRelation('roles')->contains('id', $role->getKey()))
                    ->map($summary)
                    ->values()
                    ->all(),
            ]);

        $candidates = NovaRolesPermissions::memberQuery()
            ->orderBy($titleAttribute)
            ->get()
            ->map($summary)
            ->values();

        return response()->json([
            'roles' => $roles,
            'candidates' => $candidates,
            'groups' => PermissionCatalog::groups(),
        ]);
    }

    public function store(StoreRoleRequest $request, PermissionRegistrar $registrar): JsonResponse
    {
        $role = NovaRolesPermissions::roleClass()::query()->create([
            'name' => $request->string('name')->trim()->toString(),
            'guard_name' => NovaRolesPermissions::guard(),
        ]);

        $registrar->forgetCachedPermissions();
        RoleCreated::dispatch($request->user(NovaRolesPermissions::guard()), $role);

        return response()->json(['id' => $role->getKey()], 201);
    }

    public function update(UpdateRoleRequest $request, int $role, PermissionRegistrar $registrar): JsonResponse
    {
        $editable = $this->customRole($role);
        $from = (string) $editable->getAttribute('name');

        $name = $request->string('name')->trim()->toString();

        $this->keepingOwnAccess($request, static fn () => $editable->update(['name' => $name]));

        $registrar->forgetCachedPermissions();
        RoleRenamed::dispatch($request->user(NovaRolesPermissions::guard()), $editable, $from);

        return response()->json(['id' => $editable->getKey(), 'name' => $editable->getAttribute('name')]);
    }

    public function destroy(Request $request, int $role, PermissionRegistrar $registrar): JsonResponse
    {
        $this->customRole($role);

        // Check and delete under a row lock so a member assigned in between
        // cannot be silently detached by the delete.
        $name = DB::transaction(function () use ($role): string {
            $locked = $this->role($role, lock: true);

            if (DB::table((string) config('permission.table_names.model_has_roles'))->where('role_id', $locked->getKey())->exists()) {
                abort(422, 'Remove the members from this role before deleting it.');
            }

            $name = (string) $locked->getAttribute('name');
            $locked->delete();

            return $name;
        });

        $registrar->forgetCachedPermissions();
        RoleDeleted::dispatch($request->user(NovaRolesPermissions::guard()), $name);

        return response()->json(['name' => $name]);
    }
}
