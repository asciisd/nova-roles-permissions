<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Events\RoleCreated;
use Asciisd\NovaRolesPermissions\Events\RoleDeleted;
use Asciisd\NovaRolesPermissions\Events\RoleRenamed;
use Illuminate\Cache\CacheManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\User;

const ROLES_URL = '/nova-vendor/nova-roles-permissions/roles';

beforeEach(function (): void {
    $this->admin = $this->createUser('Admin');
    $this->defineAbility(fn (User $user): bool => $user->is($this->admin));
});

it('lists roles with permissions and members', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::create(['name' => 'posts.view', 'guard_name' => 'web']));
    $member = $this->createUser('Member');
    $member->assignRole($role);
    Role::create(['name' => 'other-guard', 'guard_name' => 'api']);
    config()->set('nova-roles-permissions.system_roles', ['editor']);

    $response = $this->actingAs($this->admin)->getJson(ROLES_URL)->assertOk();

    $response->assertJsonCount(1, 'roles')
        ->assertJsonPath('roles.0.name', 'editor')
        ->assertJsonPath('roles.0.is_system', true)
        ->assertJsonPath('roles.0.is_locked', false)
        ->assertJsonPath('roles.0.permissions', ['posts.view'])
        ->assertJsonPath('roles.0.members.0.id', $member->id)
        ->assertJsonPath('roles.0.members.0.title', 'Member')
        ->assertJsonPath('roles.0.members.0.subtitle', $member->email)
        ->assertJsonCount(2, 'candidates')
        ->assertJsonCount(1, 'groups');
});

it('loads members only from users holding a role on the managed guard', function (): void {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $member = $this->createUser('Member');
    $member->assignRole($role);
    $this->createUser('Loner');
    // Attached directly: Spatie refuses assigning a role of a guard the
    // model does not use.
    $elsewhere = $this->createUser('Elsewhere');
    DB::table('model_has_roles')->insert([
        'role_id' => Role::create(['name' => 'api-role', 'guard_name' => 'api'])->id,
        'model_type' => User::class,
        'model_id' => $elsewhere->id,
    ]);

    $retrieved = 0;
    Event::listen('eloquent.retrieved: '.User::class, function () use (&$retrieved): void {
        $retrieved++;
    });

    $response = $this->actingAs($this->admin)->getJson(ROLES_URL)->assertOk();

    $response->assertJsonCount(1, 'roles')
        ->assertJsonCount(1, 'roles.0.members')
        ->assertJsonPath('roles.0.members.0.id', $member->id)
        ->assertJsonCount(4, 'candidates');

    // One member plus four candidates: users without a role on this guard
    // are never loaded for the member lists.
    expect($retrieved)->toBe(5);
});

it('scopes candidates with the member scope', function (): void {
    $this->createUser('Zed');
    config()->set('nova-roles-permissions.member_scope', OnlyZedScope::class);

    $this->actingAs($this->admin)->getJson(ROLES_URL)
        ->assertJsonCount(1, 'candidates')
        ->assertJsonPath('candidates.0.title', 'Zed');
});

it('denies unauthorized users', function (): void {
    $this->actingAs($this->createUser('Nobody'))->getJson(ROLES_URL)->assertForbidden();
    $this->actingAs($this->createUser('Nobody2'))->postJson(ROLES_URL, ['name' => 'x'])->assertForbidden();
});

it('creates a role on the configured guard', function (): void {
    Event::fake([RoleCreated::class]);

    $response = $this->actingAs($this->admin)->postJson(ROLES_URL, ['name' => ' support '])->assertCreated();

    $role = Role::query()->findOrFail($response->json('id'));
    expect($role->name)->toBe('support')->and($role->guard_name)->toBe('web');
    Event::assertDispatched(RoleCreated::class, fn (RoleCreated $e): bool => $e->role->is($role) && $e->actor->is($this->admin));

    $this->actingAs($this->admin)->postJson(ROLES_URL, ['name' => 'support'])->assertUnprocessable();
});

it('validates the trimmed role name', function (): void {
    // Without TrimStrings (apps may drop it from the stack), the request
    // itself must trim before checking uniqueness.
    $this->withoutMiddleware(TrimStrings::class);
    Role::create(['name' => 'support', 'guard_name' => 'web']);
    $other = Role::create(['name' => 'other', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->postJson(ROLES_URL, ['name' => ' support '])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->actingAs($this->admin)->putJson(ROLES_URL.'/'.$other->id, ['name' => ' support '])
        ->assertUnprocessable()->assertJsonValidationErrors('name');

    expect(Role::query()->where('name', 'support')->count())->toBe(1)
        ->and($other->fresh()->name)->toBe('other');
});

it('allows a name used on another guard', function (): void {
    Role::create(['name' => 'support', 'guard_name' => 'api']);

    $this->actingAs($this->admin)->postJson(ROLES_URL, ['name' => 'support'])->assertCreated();
});

it('renames a custom role', function (): void {
    Event::fake([RoleRenamed::class]);
    $role = Role::create(['name' => 'old', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(ROLES_URL.'/'.$role->id, ['name' => 'new'])
        ->assertOk()->assertJson(['id' => $role->id, 'name' => 'new']);

    expect($role->fresh()->name)->toBe('new');
    Event::assertDispatched(RoleRenamed::class, fn (RoleRenamed $e): bool => $e->from === 'old' && $e->role->name === 'new');
});

it("refuses a rename that removes the actor's own access", function (): void {
    Event::fake([RoleRenamed::class]);
    $role = Role::create(['name' => 'managers', 'guard_name' => 'web']);
    $this->admin->assignRole($role);
    $this->defineAbility(static fn (User $user): bool => $user->hasRole('managers'));

    $this->actingAs($this->admin)->putJson(ROLES_URL.'/'.$role->id, ['name' => 'renamed'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This change would remove your own access to roles and permissions.');

    expect($role->fresh()->name)->toBe('managers');
    Event::assertNotDispatched(RoleRenamed::class);
});

it('allows keeping the same name on rename', function (): void {
    $role = Role::create(['name' => 'same', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(ROLES_URL.'/'.$role->id, ['name' => 'same'])->assertOk();
});

it('refuses renaming a system role', function (): void {
    config()->set('nova-roles-permissions.system_roles', ['core']);
    $role = Role::create(['name' => 'core', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(ROLES_URL.'/'.$role->id, ['name' => 'x'])
        ->assertForbidden()->assertJsonPath('message', 'Built-in roles cannot be renamed or deleted.');
});

it('refuses renaming a locked role', function (): void {
    config()->set('nova-roles-permissions.locked_roles', ['owner']);
    $role = Role::create(['name' => 'owner', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->putJson(ROLES_URL.'/'.$role->id, ['name' => 'x'])
        ->assertForbidden()->assertJsonPath('message', 'This role is locked.');
});

it('deletes an empty custom role', function (): void {
    Event::fake([RoleDeleted::class]);
    $role = Role::create(['name' => 'temp', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->deleteJson(ROLES_URL.'/'.$role->id)->assertOk()->assertJson(['name' => 'temp']);

    expect(Role::query()->count())->toBe(0);
    Event::assertDispatched(RoleDeleted::class, fn (RoleDeleted $e): bool => $e->name === 'temp');
});

it('refuses deleting a role with members', function (): void {
    $role = Role::create(['name' => 'busy', 'guard_name' => 'web']);
    $this->createUser('Member')->assignRole($role);

    $this->actingAs($this->admin)->deleteJson(ROLES_URL.'/'.$role->id)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Remove the members from this role before deleting it.');
    expect(Role::query()->count())->toBe(1);
});

it('404s for a role on another guard', function (): void {
    $role = Role::create(['name' => 'elsewhere', 'guard_name' => 'api']);

    $this->actingAs($this->admin)->putJson(ROLES_URL.'/'.$role->id, ['name' => 'x'])->assertNotFound();
    $this->actingAs($this->admin)->deleteJson(ROLES_URL.'/'.$role->id)->assertNotFound();
});

it('forgets the permission cache after a write', function (): void {
    $registrar = new class(app(CacheManager::class)) extends PermissionRegistrar
    {
        public int $forgotten = 0;

        public function forgetCachedPermissions(): bool
        {
            $this->forgotten++;

            return parent::forgetCachedPermissions();
        }
    };
    $this->app->instance(PermissionRegistrar::class, $registrar);

    // Spatie's own model events also flush the cache, so measure what the
    // model alone does and require the controller to add one more flush.
    Role::create(['name' => 'baseline', 'guard_name' => 'web']);
    $baseline = $registrar->forgotten;
    $registrar->forgotten = 0;

    $this->actingAs($this->admin)->postJson(ROLES_URL, ['name' => 'cached'])->assertCreated();

    expect($registrar->forgotten)->toBe($baseline + 1);
});

class OnlyZedScope
{
    public function __invoke(Builder $query): void
    {
        $query->where('name', 'Zed');
    }
}
