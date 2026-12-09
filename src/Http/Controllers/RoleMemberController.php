<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Controllers;

use Asciisd\NovaRolesPermissions\Events\RoleMemberAdded;
use Asciisd\NovaRolesPermissions\Events\RoleMemberRemoved;
use Asciisd\NovaRolesPermissions\Http\Concerns\KeepsOwnAccess;
use Asciisd\NovaRolesPermissions\Http\Concerns\ResolvesRole;
use Asciisd\NovaRolesPermissions\Http\Requests\StoreRoleMemberRequest;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RoleMemberController
{
    use KeepsOwnAccess;
    use ResolvesRole;

    public function store(StoreRoleMemberRequest $request, int $role, PermissionRegistrar $registrar): JsonResponse
    {
        $this->editableRole($role);

        // StoreRoleMemberRequest already proved the user is inside the member scope.
        $userModel = NovaRolesPermissions::userModel();
        $user = $userModel::query()->findOrFail($request->integer('user_id'));

        // Same row lock as RoleController::destroy, so a concurrent delete
        // cannot detach a member added in between.
        [$locked, $added] = DB::transaction(function () use ($role, $user): array {
            $locked = $this->role($role, lock: true);

            if ($user->hasRole($locked)) {
                return [$locked, false];
            }

            $user->assignRole($locked);

            return [$locked, true];
        });

        if ($added) {
            $registrar->forgetCachedPermissions();
            RoleMemberAdded::dispatch($request->user(NovaRolesPermissions::guard()), $locked, $user);
        }

        return response()->json(NovaRolesPermissions::memberSummary($user));
    }

    public function destroy(Request $request, int $role, int $user, PermissionRegistrar $registrar): JsonResponse
    {
        $editable = $this->editableRole($role);

        $userModel = NovaRolesPermissions::userModel();
        $member = $userModel::query()->findOrFail($user);

        $actor = $request->user(NovaRolesPermissions::guard());

        abort_if(
            $actor instanceof $userModel && $actor->is($member),
            422,
            'You cannot remove yourself from a role.',
        );

        if ($member->hasRole($editable)) {
            $this->keepingOwnAccess($request, static fn () => $member->removeRole($editable));

            $registrar->forgetCachedPermissions();
            RoleMemberRemoved::dispatch($actor, $editable, $member);
        }

        return response()->json(['id' => $member->getKey()]);
    }
}
