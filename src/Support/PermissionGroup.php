<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

final readonly class PermissionGroup
{
    public function __construct(
        public string $module,
        public string $group,
        public string $label,
    ) {}
}
