<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

use Asciisd\NovaRolesPermissions\Contracts\PermissionGrouper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Groups by name: the first word is the label, the rest is the group, so
 * `manage-invoices` reads "Manage" under "Invoices" and `viewAnyInvoice`
 * reads "View Any" under "Invoice". A non-empty `group` attribute wins.
 */
class DefaultPermissionGrouper implements PermissionGrouper
{
    private const MODULE = 'Permissions';

    private const FALLBACK_GROUP = 'General';

    public function group(Model $permission): PermissionGroup
    {
        $name = (string) $permission->getAttribute('name');
        $storedGroup = $permission->getAttribute('group');

        if (is_string($storedGroup) && $storedGroup !== '') {
            return new PermissionGroup(self::MODULE, $storedGroup, Str::headline($name));
        }

        $crud = $this->groupCrudName($name);

        if ($crud !== null) {
            return $crud;
        }

        /** @var array<int, string> $words */
        $words = preg_split('/[-_.\s]+|(?<=[a-z0-9])(?=[A-Z])/', $name, flags: PREG_SPLIT_NO_EMPTY);

        if (count($words) < 2) {
            return new PermissionGroup(self::MODULE, self::FALLBACK_GROUP, Str::headline($name));
        }

        $labelLength = count($words) > 2 && strtolower($words[1]) === 'any' ? 2 : 1;

        return new PermissionGroup(
            self::MODULE,
            Str::headline(implode(' ', array_slice($words, $labelLength))),
            Str::headline(implode(' ', array_slice($words, 0, $labelLength))),
        );
    }

    /**
     * A CRUD name: the longest configured ability that prefixes the name and
     * is followed by an uppercase letter is the label, the rest the group.
     */
    private function groupCrudName(string $name): ?PermissionGroup
    {
        $abilities = CrudPermissions::abilities();
        usort($abilities, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($abilities as $ability) {
            $remainder = substr($name, strlen($ability));

            if ($ability !== '' && str_starts_with($name, $ability) && preg_match('/^[A-Z]/', $remainder) === 1) {
                return new PermissionGroup(self::MODULE, Str::headline($remainder), Str::headline($ability));
            }
        }

        return null;
    }
}
