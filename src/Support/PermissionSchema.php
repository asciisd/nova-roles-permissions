<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Support\Facades\Schema;

class PermissionSchema
{
    /**
     * Whether the permissions table has the optional `group` column.
     */
    public static function supportsGroup(): bool
    {
        $permissionClass = NovaRolesPermissions::permissionClass();
        $model = new $permissionClass;

        return Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), 'group');
    }
}
