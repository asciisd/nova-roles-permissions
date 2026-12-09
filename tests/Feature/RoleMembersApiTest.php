<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Events\RoleMemberAdded;
use Asciisd\NovaRolesPermissions\Events\RoleMemberRemoved;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\User;

beforeEach(function (): void {
    $this->admin = $this->createUser('Admin');
    $this->defineAbility(fn (User $user): bool => $user->is($this->admin));
});

function membersUrl(Role $role, ?User $user = null): string
{
    return '/nova-vendor/nova-roles-permissions/roles/'.$role->id.'/members'.($user ? '/'.$user->id : '');
}

it('adds a user to a role', function (): void {
    Event::fake([RoleMemberAdded::class]);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = $this->createUser('Member');

    $this->actingAs($this->admin)->postJson(membersUrl($role), ['user_id' => $user->id])
        ->assertOk()
        ->assertExactJson(['id' => $user->id, 'title' => 'Member', 'subtitle' => $user->email]);

    expect($user->fresh()->hasRole('editor'))->toBeTrue();
    Event::assertDispatched(RoleMemberAdded::class, fn (RoleMemberAdded $e): bool => $e->role->is($role)
        && $e->user->is($user)
        && $e->actor->is($this->admin));
});

it('rejects an unknown user', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->postJson(membersUrl($role), ['user_id' => 9999])->assertUnprocessable();
    $this->actingAs($this->admin)->postJson(membersUrl($role), [])->assertUnprocessable();
});

it('removes a user from a role', function (): void {
    Event::fake([RoleMemberRemoved::class]);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = $this->createUser('Member');
    $user->assignRole($role);

    $this->actingAs($this->admin)->deleteJson(membersUrl($role, $user))
        ->assertOk()->assertExactJson(['id' => $user->id]);

    expect($user->fresh()->hasRole('editor'))->toBeFalse();
    Event::assertDispatched(RoleMemberRemoved::class, fn (RoleMemberRemoved $e): bool => $e->role->is($role)
        && $e->user->is($user)
        && $e->actor->is($this->admin));
});

it('removes an unrelated member under a permission-based Gate', function (): void {
    Event::fake([RoleMemberRemoved::class]);
    Permission::create(['name' => 'manage-roles', 'guard_name' => 'web']);
    $managers = Role::create(['name' => 'managers', 'guard_name' => 'web']);
    $managers->givePermissionTo('manage-roles');
    $this->admin->assignRole($managers);
    $other = $this->createUser('Other');
    $other->assignRole($managers);
    $this->defineAbility(static fn (User $user): bool => $user->hasPermissionTo('manage-roles', 'web'));

    $this->actingAs($this->admin)->deleteJson(membersUrl($managers, $other))
        ->assertOk()->assertExactJson(['id' => $other->id]);

    expect($other->fresh()->hasRole('managers'))->toBeFalse()
        ->and($this->admin->fresh()->hasRole('managers'))->toBeTrue();
    Event::assertDispatched(RoleMemberRemoved::class);
});

it('answers 404 when removing an unknown user', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->deleteJson('/nova-vendor/nova-roles-permissions/roles/'.$role->id.'/members/9999')
        ->assertNotFound();
});

it('refuses removing yourself from a role', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->admin->assignRole($role);

    $this->actingAs($this->admin)->deleteJson(membersUrl($role, $this->admin))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'You cannot remove yourself from a role.');

    expect($this->admin->fresh()->hasRole('editor'))->toBeTrue();
});

it('refuses members on a locked role', function (): void {
    config()->set('nova-roles-permissions.locked_roles', ['root']);
    $role = Role::create(['name' => 'root', 'guard_name' => 'web']);
    $user = $this->createUser('Member');
    $other = $this->createUser('Other');
    $other->assignRole($role);

    $this->actingAs($this->admin)->postJson(membersUrl($role), ['user_id' => $user->id])
        ->assertForbidden()->assertJsonPath('message', 'This role is locked.');
    $this->actingAs($this->admin)->deleteJson(membersUrl($role, $other))
        ->assertForbidden()->assertJsonPath('message', 'This role is locked.');

    expect($user->fresh()->hasRole('root'))->toBeFalse()->and($other->fresh()->hasRole('root'))->toBeTrue();
});

it('rejects a user outside the member scope', function (): void {
    config()->set('nova-roles-permissions.member_scope', OnlyAllowedDomainScope::class);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $outside = $this->createUser('Outside');
    $inside = User::query()->create(['name' => 'Inside', 'email' => 'inside@allowed.test']);

    $this->actingAs($this->admin)->postJson(membersUrl($role), ['user_id' => $outside->id])->assertUnprocessable();
    $this->actingAs($this->admin)->postJson(membersUrl($role), ['user_id' => $inside->id])->assertOk();

    expect($outside->fresh()->hasRole('editor'))->toBeFalse()->and($inside->fresh()->hasRole('editor'))->toBeTrue();
});

it('allows assigning a system role', function (): void {
    config()->set('nova-roles-permissions.system_roles', ['admin']);
    $role = Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $user = $this->createUser('Member');

    $this->actingAs($this->admin)->postJson(membersUrl($role), ['user_id' => $user->id])->assertOk();

    expect($user->fresh()->hasRole('admin'))->toBeTrue();
});

it('denies unauthorized users', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = $this->createUser('Member');
    $nobody = $this->createUser('Nobody');

    $this->actingAs($nobody)->postJson(membersUrl($role), ['user_id' => $user->id])->assertForbidden();
    $this->actingAs($nobody)->deleteJson(membersUrl($role, $user))->assertForbidden();
});

it('does not dispatch an event when adding an existing member', function (): void {
    Event::fake([RoleMemberAdded::class]);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = $this->createUser('Member');
    $user->assignRole($role);

    $this->actingAs($this->admin)->postJson(membersUrl($role), ['user_id' => $user->id])
        ->assertOk()->assertJsonPath('id', $user->id);

    Event::assertNotDispatched(RoleMemberAdded::class);
});

it('does not dispatch an event when removing a non-member', function (): void {
    Event::fake([RoleMemberRemoved::class]);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $user = $this->createUser('Member');

    $this->actingAs($this->admin)->deleteJson(membersUrl($role, $user))
        ->assertOk()->assertExactJson(['id' => $user->id]);

    Event::assertNotDispatched(RoleMemberRemoved::class);
});

class OnlyAllowedDomainScope
{
    public function __invoke(Builder $query): void
    {
        $query->where('email', 'like', '%@allowed.test');
    }
}
