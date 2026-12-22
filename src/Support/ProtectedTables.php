<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use Throwable;

/**
 * The tables behind roles and permissions: the ones Spatie's config names and
 * the ones the role and permission classes name.
 */
final class ProtectedTables
{
    /**
     * Matched by the name as written and by the name in the database, which
     * includes the connection's prefix: `roles` with the prefix `tenant_` and
     * an unprefixed `tenant_roles` are one table. The connection itself is
     * ignored on purpose: two connections can reach the same database, and
     * refusing too much is the safe mistake here.
     */
    public static function contains(string $table, Connection $connection): bool
    {
        $protected = self::names();
        $prefixed = [];

        foreach (self::prefixes() as $prefix) {
            foreach ($protected as $name) {
                $prefixed[] = Str::lower($prefix).$name;
            }
        }

        return in_array(self::name($table), $protected, true)
            || in_array(self::nameInDatabase($table, $connection), $prefixed, true);
    }

    /**
     * The table's name with the connection's prefix, without its schema.
     */
    public static function nameInDatabase(string $table, Connection $connection): string
    {
        return Str::lower($connection->getTablePrefix()).self::name($table);
    }

    private static function name(string $table): string
    {
        return Str::lower(Str::afterLast($table, '.'));
    }

    /**
     * @return array<int, string>
     */
    private static function names(): array
    {
        return array_map(self::name(...), [
            ...array_values((array) config('permission.table_names', [])),
            (new (NovaRolesPermissions::roleClass()))->getTable(),
            (new (NovaRolesPermissions::permissionClass()))->getTable(),
        ]);
    }

    /**
     * The prefixes Spatie's tables may be stored under. The pivot tables have
     * no class of their own: they are written on the connection of the role,
     * the permission or the user.
     *
     * @return array<int, string>
     */
    private static function prefixes(): array
    {
        $models = [NovaRolesPermissions::roleClass(), NovaRolesPermissions::permissionClass()];

        try {
            $models[] = NovaRolesPermissions::userModel();
        } catch (Throwable) {
            // No user model is configured: the tool reports that itself.
        }

        return array_values(array_unique(array_map(
            static fn (string $model): string => (new $model)->getConnection()->getTablePrefix(),
            $models,
        )));
    }
}
