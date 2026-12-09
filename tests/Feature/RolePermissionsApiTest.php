<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Events\RolePermissionsSynced;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\User;

beforeEach(function (): void {
    $this->admin = $this->createUser('Admin');
    $this->defineAbility(fn (User $user): bool => $user->is($this->admin));
    foreach (['a', 'b', 'c'] as $name) {
        Permission::create(['name' => $name, 'guard_name' => 'web']);
    }
});

function permissionsUrl(Role $role): string
{
    return '/nova-vendor/nova-roles-permissions/roles/'.$role->id.'/permissions';
}

it('syncs permissions and reports the diff', function (): void {
    Event::fake([RolePermissionsSynced::class]);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(['a', 'b']);

    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => ['b', 'c', 'c']])
        ->assertOk()->assertExactJson(['permissions' => ['b', 'c']]);

    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['b', 'c']);
    Event::assertDispatched(RolePermissionsSynced::class, fn (RolePermissionsSynced $e): bool => $e->role->is($role)
        && $e->actor->is($this->admin)
        && $e->added === ['c']
        && $e->removed === ['a']);
});

it('rejects an unknown permission', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => ['a', 'nope']])
        ->assertUnprocessable()->assertJsonValidationErrors('permissions');
});

it('rejects a permission from another guard', function (): void {
    Permission::create(['name' => 'api.only', 'guard_name' => 'api']);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => ['api.only']])
        ->assertUnprocessable();
});

it('refuses changing a locked role', function (): void {
    config()->set('nova-roles-permissions.locked_roles', ['owner']);
    $role = Role::create(['name' => 'owner', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => ['a']])
        ->assertForbidden()->assertJsonPath('message', 'This role is locked.');
});

it("allows changing a system role's permissions", function (): void {
    config()->set('nova-roles-permissions.system_roles', ['core']);
    $role = Role::create(['name' => 'core', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => ['a']])->assertOk();

    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['a']);
});

it('accepts an empty list', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo('a');

    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => []])
        ->assertOk()->assertExactJson(['permissions' => []]);

    expect($role->fresh()->permissions)->toHaveCount(0);
});

it('denies unauthorized users', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->actingAs($this->createUser('Nobody'))->putJson(permissionsUrl($role), ['permissions' => []])->assertForbidden();
});

it("refuses a sync that removes the actor's own access", function (): void {
    Event::fake([RolePermissionsSynced::class]);
    Permission::create(['name' => 'manage-roles', 'guard_name' => 'web']);
    $role = Role::create(['name' => 'managers', 'guard_name' => 'web']);
    $role->givePermissionTo(['manage-roles', 'a']);
    $this->admin->assignRole($role);
    $this->defineAbility(static fn (User $user): bool => $user->hasPermissionTo('manage-roles', 'web'));

    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => ['a']])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This change would remove your own access to roles and permissions.');

    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['a', 'manage-roles'])
        ->and($this->admin->fresh()->hasPermissionTo('manage-roles', 'web'))->toBeTrue();
    Event::assertNotDispatched(RolePermissionsSynced::class);

    // The refused change left nothing stale behind: the actor still gets in.
    $this->actingAs($this->admin)->putJson(permissionsUrl($role), ['permissions' => ['manage-roles', 'b']])->assertOk();
});
