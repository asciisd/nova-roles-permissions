<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Concerns;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Database\Eloquent\Model;

trait ResolvesRole
{
    /**
     * A role of the managed guard; 404 for any other guard.
     */
    protected function role(int $roleId, bool $lock = false): Model
    {
        /** @var Model */
        return NovaRolesPermissions::roleClass()::query()
            ->where('guard_name', NovaRolesPermissions::guard())
            ->when($lock, static fn ($query) => $query->lockForUpdate())
            ->findOrFail($roleId);
    }

    /**
     * A role that is not locked.
     */
    protected function editableRole(int $roleId): Model
    {
        $role = $this->role($roleId);

        abort_if(
            in_array($role->getAttribute('name'), NovaRolesPermissions::config('locked_roles', []), true),
            403,
            'This role is locked.',
        );

        return $role;
    }

    /**
     * Code refers to system roles by name, so renaming or deleting one would
     * break the features that depend on it.
     */
    protected function customRole(int $roleId): Model
    {
        $role = $this->editableRole($roleId);

        abort_if(
            in_array($role->getAttribute('name'), NovaRolesPermissions::config('system_roles', []), true),
            403,
            'Built-in roles cannot be renamed or deleted.',
        );

        return $role;
    }
}
