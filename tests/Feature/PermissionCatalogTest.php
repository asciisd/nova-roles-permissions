<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\PermissionCatalog;
use Tests\Fixtures\UppercaseGrouper;

function seedCatalog(): void
{
    $permission = NovaRolesPermissions::permissionClass();
    $role = NovaRolesPermissions::roleClass();

    foreach (['manage-invoices', 'manage-tickets', 'access-nova'] as $name) {
        $permission::query()->create(['name' => $name, 'guard_name' => 'web']);
    }
    $permission::query()->create(['name' => 'other-thing', 'guard_name' => 'admin']);

    $role::query()->create(['name' => 'accountant', 'guard_name' => 'web'])->givePermissionTo('manage-invoices');
}

it('lists grouped permissions of the guard with role counts', function (): void {
    seedCatalog();
    config(['nova-roles-permissions.restricted_permissions' => ['access-nova']]);

    $groups = PermissionCatalog::groups();
    $names = collect($groups)->pluck('permissions')->flatten(1)->pluck('name');

    expect($names->sort()->values()->all())->toBe(['access-nova', 'manage-invoices', 'manage-tickets'])
        ->and(collect($groups)->pluck('key')->all())->toBe(['Permissions/Invoices', 'Permissions/Nova', 'Permissions/Tickets']);

    $invoices = collect($groups)->firstWhere('key', 'Permissions/Invoices');
    expect($invoices['module'])->toBe('Permissions')
        ->and($invoices['group'])->toBe('Invoices')
        ->and($invoices['label'])->toBe('Invoices')
        ->and($invoices['permissions'])->toBe([
            ['name' => 'manage-invoices', 'label' => 'Manage', 'restricted' => false, 'roles_count' => 1],
        ]);

    $nova = collect($groups)->firstWhere('key', 'Permissions/Nova');
    expect($nova['permissions'][0]['restricted'])->toBeTrue()
        ->and($nova['permissions'][0]['roles_count'])->toBe(0);
});

it('uses the configured grouper', function (): void {
    seedCatalog();
    config(['nova-roles-permissions.grouper' => UppercaseGrouper::class]);

    $groups = PermissionCatalog::groups();

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['key'])->toBe('Custom Module/Everything')
        ->and(collect($groups[0]['permissions'])->pluck('label')->sort()->values()->all())
        ->toBe(['ACCESS-NOVA', 'MANAGE-INVOICES', 'MANAGE-TICKETS']);
});
