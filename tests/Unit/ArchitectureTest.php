<?php

declare(strict_types=1);

arch('the package never references the host application')
    ->expect('Asciisd\NovaRolesPermissions')
    ->not->toUse('App');

arch('every package file declares strict types')
    ->expect('Asciisd\NovaRolesPermissions')
    ->toUseStrictTypes();

/*
 * Pest's arch `toUse` only sees classes that can be autoloaded, and the
 * package has no `App\` namespace, so a reference to a host class such as
 * `App\Models\Admin` slips past the arch test above. Scan the source instead.
 */
it('has no App namespace reference in its source', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (['src', 'config', 'routes'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && preg_match('/(?<![\w\\\\])\\\\?App\\\\/', (string) file_get_contents($file->getPathname())) === 1) {
                $offenders[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});
