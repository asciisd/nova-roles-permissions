<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\DefaultPermissionGrouper;
use Tests\TestCase;

uses(TestCase::class);

it('groups a permission name', function (string $name, string $group, string $label): void {
    $class = NovaRolesPermissions::permissionClass();
    $result = (new DefaultPermissionGrouper)->group(new $class(['name' => $name]));

    expect($result->module)->toBe('Permissions')
        ->and($result->group)->toBe($group)
        ->and($result->label)->toBe($label);
})->with([
    ['manage-invoices', 'Invoices', 'Manage'],
    ['access-nova', 'Nova', 'Access'],
    ['publish.blog_posts', 'Blog Posts', 'Publish'],
    ['deleteInvoice', 'Invoice', 'Delete'],
    ['viewAnyInvoice', 'Invoice', 'View Any'],
    ['dashboard', 'General', 'Dashboard'],
    ['forceDeleteInvoice', 'Invoice', 'Force Delete'],
    ['viewAnyApplicantStageHistory', 'Applicant Stage History', 'View Any'],
    ['restoreInvoice', 'Invoice', 'Restore'],
    ['viewer', 'General', 'Viewer'],
    ['viewinvoice', 'General', 'Viewinvoice'],
]);

it('uses the group attribute when present', function (): void {
    $class = NovaRolesPermissions::permissionClass();
    $permission = new $class(['name' => 'refundPayment']);
    $permission->setAttribute('group', 'Billing');

    $result = (new DefaultPermissionGrouper)->group($permission);

    expect($result->group)->toBe('Billing')
        ->and($result->label)->toBe('Refund Payment')
        ->and($result->module)->toBe('Permissions');
});
