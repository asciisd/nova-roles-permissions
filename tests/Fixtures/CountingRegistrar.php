<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Spatie\Permission\PermissionRegistrar;

class CountingRegistrar extends PermissionRegistrar
{
    public int $forgotten = 0;

    public function forgetCachedPermissions(): bool
    {
        $this->forgotten++;

        return parent::forgetCachedPermissions();
    }
}
