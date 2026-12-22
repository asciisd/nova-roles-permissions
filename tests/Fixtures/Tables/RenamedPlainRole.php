<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

/**
 * A plain model on the table that RenamedTableRole names.
 */
class RenamedPlainRole extends PlainRole
{
    protected $table = 'plain_roles';
}
