<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Console;

use Asciisd\NovaRolesPermissions\Support\CrudPermissions;
use Illuminate\Console\Command;

class CreateCrudPermissionsCommand extends Command
{
    protected $signature = 'nova-roles-permissions:crud {models?* : Model basenames or class names} {--all : Every offered model}';

    protected $description = 'Create the per-model CRUD permissions for the offered models';

    public function handle(): int
    {
        /** @var array<int, string> $names */
        $names = $this->argument('models');

        if ($names === [] && ! $this->option('all')) {
            $this->error('Name at least one model, or pass --all.');

            return self::FAILURE;
        }

        $models = $this->option('all') ? $this->allModels() : $this->resolveAll($names);

        if ($models === null) {
            return self::FAILURE;
        }

        if ($models === []) {
            $this->info('No models are offered for CRUD permissions.');

            return self::SUCCESS;
        }

        foreach ($models as $model) {
            $result = CrudPermissions::create($model);

            $this->line(sprintf('%s: created %d, skipped %d', class_basename($model), count($result['created']), count($result['skipped'])));
        }

        return self::SUCCESS;
    }

    /**
     * Every offered model; null after reporting colliding basenames.
     *
     * @return array<int, class-string>|null
     */
    private function allModels(): ?array
    {
        $models = CrudPermissions::models();
        $byBasename = [];

        foreach ($models as $model) {
            $byBasename[class_basename($model)][] = $model;
        }

        $collisions = array_filter($byBasename, static fn (array $group): bool => count($group) > 1);

        if ($collisions === []) {
            return $models;
        }

        foreach ($collisions as $basename => $group) {
            $this->error(sprintf('"%s" is shared by: %s.', $basename, implode(', ', $group)));
        }

        $this->error('Name these models explicitly by their full class name instead of using --all.');

        return null;
    }

    /**
     * Resolve every name before creating anything; null after reporting the
     * first unknown or ambiguous one.
     *
     * @param  array<int, string>  $names
     * @return array<int, class-string>|null
     */
    private function resolveAll(array $names): ?array
    {
        $resolved = [];

        foreach ($names as $name) {
            $needle = ltrim($name, '\\');
            $candidates = array_values(array_filter(
                CrudPermissions::models(),
                static fn (string $model): bool => $model === $needle || class_basename($model) === $needle,
            ));

            if (count($candidates) > 1) {
                $this->error(sprintf('"%s" is ambiguous; use the full class name: %s.', $name, implode(', ', $candidates)));

                return null;
            }

            if ($candidates === []) {
                $this->error(sprintf('"%s" is not an offered model.', $name));

                return null;
            }

            $resolved[] = $candidates[0];
        }

        return array_values(array_unique($resolved));
    }
}
