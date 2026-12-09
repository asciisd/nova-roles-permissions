<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

class RoleMemberRemoved
{
    use Dispatchable;

    public function __construct(public Authenticatable $actor, public Model $role, public Model $user) {}
}
