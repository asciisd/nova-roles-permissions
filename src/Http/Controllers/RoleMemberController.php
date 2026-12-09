<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Controllers;

use Asciisd\NovaRolesPermissions\Events\RoleMemberAdded;
use Asciisd\NovaRolesPermissions\Events\RoleMemberRemoved;
use Asciisd\NovaRolesPermissions\Http\Concerns\ResolvesRole;
use Asciisd\NovaRolesPermissions\Http\Requests\StoreRoleMemberRequest;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RoleMemberController
{
    use ResolvesRole;

    public function store(StoreRoleMemberRequest $request, int $role, PermissionRegistrar $registrar): JsonResponse
    {
        $this->editableRole($role);

        $user = NovaRolesPermissions::memberQuery()->findOrFail($request->integer('user_id'));

        // Same row lock as RoleController::destroy, so a concurrent delete
        // cannot detach a member added in between.
        $locked = DB::transaction(function () use ($role, $user) {
            $locked = $this->role($role, lock: true);
            $user->assignRole($locked);

            return $locked;
        });

        $registrar->forgetCachedPermissions();
        RoleMemberAdded::dispatch($request->user(NovaRolesPermissions::guard()), $locked, $user);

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

        $member->removeRole($editable);

        $registrar->forgetCachedPermissions();
        RoleMemberRemoved::dispatch($actor, $editable, $member);

        return response()->json(['id' => $member->getKey()]);
    }
}
