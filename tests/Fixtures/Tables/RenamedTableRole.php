<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use Spatie\Permission\Models\Role;

/**
 * A role class that names its own table instead of using Spatie's config.
 */
class RenamedTableRole extends Role
{
    public function getTable(): string
    {
        return 'plain_roles';
    }
}
