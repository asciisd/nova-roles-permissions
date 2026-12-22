<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

/**
 * A plain model on the table PrefixedRole is stored in.
 */
class UnprefixedRole extends PlainRole
{
    protected $table = 'tenant_roles';
}
