<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

class RolePermissionsSynced
{
    use Dispatchable;

    /**
     * @param  array<int, string>  $added
     * @param  array<int, string>  $removed
     */
    public function __construct(
        public Authenticatable $actor,
        public Model $role,
        public array $added,
        public array $removed,
    ) {}
}
