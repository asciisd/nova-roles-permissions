<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps Spatie's roles table without extending its class.
 */
class PlainRole extends Model
{
    protected $table = 'roles';

    /** @var list<string> */
    protected $guarded = [];
}
