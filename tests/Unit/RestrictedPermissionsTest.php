<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Support\RestrictedPermissions;
use Tests\TestCase;

uses(TestCase::class);

it('matches exact names and prefix patterns', function (): void {
    config(['nova-roles-permissions.restricted_permissions' => ['delete-*', 'access-nova']]);

    expect(RestrictedPermissions::matches('delete-users'))->toBeTrue()
        ->and(RestrictedPermissions::matches('access-nova'))->toBeTrue()
        ->and(RestrictedPermissions::matches('manage-invoices'))->toBeFalse();
});
