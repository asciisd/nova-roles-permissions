<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Support\Str;

final class RestrictedPermissions
{
    /**
     * Whether the permission needs a confirm step before being granted:
     * an exact name or a `prefix*` pattern from the config.
     */
    public static function matches(string $name): bool
    {
        /** @var array<int, string> $patterns */
        $patterns = NovaRolesPermissions::config('restricted_permissions', []);

        foreach ($patterns as $pattern) {
            if (str_ends_with($pattern, '*') ? Str::startsWith($name, substr($pattern, 0, -1)) : $name === $pattern) {
                return true;
            }
        }

        return false;
    }
}
