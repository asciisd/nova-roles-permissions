<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use WeakMap;

/**
 * Refuses writes to the pivot tables of the given relations while a callback
 * runs. A form that posts the current roles back writes none, so a write here
 * means the roles changed after they were compared.
 */
final class RefusedPivotWrites
{
    /**
     * The table a statement writes: the first one it names, never one of a
     * subquery. MySQL and SQL Server may put an alias or a limit before `from`.
     */
    private const TARGET = '/^\s*(?:insert\s+(?:or\s+\w+\s+|ignore\s+)?into|replace\s+into|update|delete\s+(?:(?!from\s)\S+\s+){0,2}from|truncate(?:\s+table)?)\s+([^\s(;]+)/is';

    /**
     * The tables refused now, per connection. A connection keeps its
     * listeners for as long as it lives, so each is given only one.
     *
     * @var WeakMap<Connection, array<int, string>>|null
     */
    private static ?WeakMap $refused = null;

    /**
     * @template TResult
     *
     * @param  array<int, BelongsToMany>  $relations
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function during(array $relations, Closure $callback): mixed
    {
        self::$refused ??= new WeakMap;
        $connections = [];

        foreach ($relations as $relation) {
            // Rows are written on the related model's connection, or on the
            // parent's when the relation has its own pivot class.
            foreach ([$relation->getRelated()->getConnection(), $relation->getParent()->getConnection()] as $connection) {
                if (! isset(self::$refused[$connection])) {
                    $connection->beforeExecuting(self::refuse(...));
                }

                self::$refused[$connection] = [
                    ...(self::$refused[$connection] ?? []),
                    ProtectedTables::nameInDatabase($relation->getTable(), $connection),
                ];
                $connections[] = $connection;
            }
        }

        try {
            return $callback();
        } finally {
            foreach ($connections as $connection) {
                self::$refused[$connection] = [];
            }
        }
    }

    /**
     * @param  array<int|string, mixed>  $bindings
     */
    private static function refuse(string $query, array $bindings, Connection $connection): void
    {
        $tables = self::$refused[$connection] ?? [];

        if ($tables === [] || preg_match(self::TARGET, $query, $matches) !== 1) {
            return;
        }

        $target = Str::lower(Str::afterLast(str_replace(['"', '`', '[', ']'], '', $matches[1]), '.'));

        abort_if(in_array($target, $tables, true), 403, 'The roles or permissions changed while this form was saved.');
    }
}
