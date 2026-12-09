<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Asciisd\NovaRolesPermissions\Contracts\PermissionGrouper;
use Asciisd\NovaRolesPermissions\Support\PermissionGroup;
use Illuminate\Database\Eloquent\Model;

class UppercaseGrouper implements PermissionGrouper
{
    public function group(Model $permission): PermissionGroup
    {
        return new PermissionGroup('Custom Module', 'Everything', strtoupper((string) $permission->getAttribute('name')));
    }
}
