<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Contracts;

use Asciisd\NovaRolesPermissions\Support\PermissionGroup;
use Illuminate\Database\Eloquent\Model;

interface PermissionGrouper
{
    /**
     * Decide where a permission is listed and how it is labelled.
     */
    public function group(Model $permission): PermissionGroup;
}
