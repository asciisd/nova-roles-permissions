<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Support;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Spatie\Permission\PermissionRegistrar;

/**
 * Per-model CRUD permission names (`{ability}{ModelBasename}`, for example
 * `deleteInvoice`), the models offered for them, and their creation.
 */
class CrudPermissions
{
    /**
     * @var array<int, string>
     */
    public const DEFAULT_ABILITIES = ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'forceDelete'];

    /**
     * The configured abilities, or the defaults when `crud.abilities` is
     * missing, empty or not a list of non-empty strings.
     *
     * @return array<int, string>
     */
    public static function abilities(): array
    {
        $abilities = NovaRolesPermissions::config('crud.abilities');

        if (! is_array($abilities) || $abilities === []) {
            return self::DEFAULT_ABILITIES;
        }

        foreach ($abilities as $ability) {
            if (! is_string($ability) || $ability === '') {
                return self::DEFAULT_ABILITIES;
            }
        }

        return array_values($abilities);
    }

    /**
     * @param  class-string|string  $model  a class-string or a basename
     */
    public static function name(string $ability, string $model): string
    {
        return $ability.class_basename($model);
    }

    /**
     * @param  class-string|string  $model  a class-string or a basename
     * @return array<int, string>
     */
    public static function namesFor(string $model): array
    {
        return array_map(
            static fn (string $ability): string => static::name($ability, $model),
            static::abilities(),
        );
    }

    /**
     * The offered models: `crud.models` plus the concrete Eloquent models
     * found by `crud.discover`, de-duplicated and sorted by basename.
     *
     * @return array<int, class-string<Model>>
     */
    public static function models(): array
    {
        /** @var array<int, class-string> $configured */
        $configured = NovaRolesPermissions::config('crud.models', []);

        $models = array_values(array_unique(array_filter(
            [...$configured, ...static::discover()],
            static fn (string $class): bool => static::isConcreteModel($class),
        )));

        usort($models, static fn (string $a, string $b): int => strcmp(class_basename($a), class_basename($b)));

        /** @var array<int, class-string<Model>> $models */
        return $models;
    }

    /**
     * The offered class-string for a class-string or basename, if any.
     * Null when a basename matches more than one offered model.
     *
     * @return class-string<Model>|null
     */
    public static function resolve(string $classOrBasename): ?string
    {
        $needle = ltrim($classOrBasename, '\\');

        $matches = [];

        foreach (static::models() as $model) {
            if ($model === $needle) {
                return $model;
            }

            if (class_basename($model) === $needle) {
                $matches[] = $model;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * Create the model's missing permissions on the configured guard.
     *
     * @return array{created: array<int, string>, skipped: array<int, string>}
     */
    public static function create(string $model): array
    {
        $permissionClass = NovaRolesPermissions::permissionClass();
        $guard = NovaRolesPermissions::guard();
        $values = PermissionSchema::supportsGroup() ? ['group' => class_basename($model)] : [];
        $created = [];
        $skipped = [];

        foreach (static::namesFor($model) as $name) {
            $permission = $permissionClass::query()->where(['name' => $name, 'guard_name' => $guard])->first();

            if ($permission === null) {
                $permission = (new $permissionClass)->forceFill(['name' => $name, 'guard_name' => $guard, ...$values]);
                $permission->save();
            }

            if ($permission->wasRecentlyCreated) {
                $created[] = $name;
            } else {
                $skipped[] = $name;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @return array<int, class-string>
     */
    private static function discover(): array
    {
        $discover = NovaRolesPermissions::config('crud.discover');

        if (! is_array($discover) || ! isset($discover['path'], $discover['namespace']) || ! is_dir($discover['path'])) {
            return [];
        }

        $namespace = rtrim((string) $discover['namespace'], '\\').'\\';
        $classes = [];

        foreach (File::allFiles($discover['path']) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            $classes[] = $namespace.$relative;
        }

        return $classes;
    }

    private static function isConcreteModel(string $class): bool
    {
        return class_exists($class)
            && is_subclass_of($class, Model::class)
            && ! (new \ReflectionClass($class))->isAbstract();
    }
}
