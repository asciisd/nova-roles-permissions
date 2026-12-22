<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

/**
 * The same table, named with its schema.
 */
class QualifiedRole extends PlainRole
{
    protected $table = 'main.roles';
}
