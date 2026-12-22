<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use Spatie\Permission\Models\Role;

/**
 * A role class on a connection with a table prefix.
 */
class PrefixedRole extends Role
{
    protected $connection = 'prefixed';
}
