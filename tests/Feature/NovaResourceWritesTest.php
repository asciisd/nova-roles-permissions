<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Nova\Nova;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\Nova\DynamicUserResource;
use Tests\Fixtures\Nova\PermissionResource;
use Tests\Fixtures\Nova\PlainRoleResource;
use Tests\Fixtures\Nova\QualifiedRoleResource;
use Tests\Fixtures\Nova\RenamedPlainRoleResource;
use Tests\Fixtures\Nova\RoleResource;
use Tests\Fixtures\Nova\TagUserResource;
use Tests\Fixtures\Nova\UnprefixedRoleResource;
use Tests\Fixtures\Nova\UserResource;
use Tests\Fixtures\Tables\PrefixedRole;
use Tests\Fixtures\Tables\RenamedTableRole;
use Tests\Fixtures\User;

/*
 * Nova's own resource endpoints write roles without passing the tool's API.
 * A resource with no policy lets every signed-in user through them.
 */
beforeEach(function (): void {
    Nova::resources([
        UserResource::class,
        DynamicUserResource::class,
        TagUserResource::class,
        RoleResource::class,
        PermissionResource::class,
        PlainRoleResource::class,
        QualifiedRoleResource::class,
    ]);

    $this->loadMigrationsFrom(__DIR__.'/../../vendor/laravel/nova/database/migrations');

    $this->manager = $this->createUser('Manager');
    $this->intruder = $this->createUser('Intruder');
    $this->role = Role::create(['name' => 'super-admin', 'guard_name' => 'web']);

    $this->defineAbility(fn (User $user): bool => $user->is($this->manager));
});

afterEach(function (): void {
    Nova::$resources = [];
});

it('refuses a role attached to a user through the user resource', function (string $endpoint): void {
    $this->actingAs($this->intruder)
        ->postJson("/nova-api/users/{$this->intruder->id}/{$endpoint}/roles?editing=true&editMode=attach", [
            'roles' => $this->role->id,
            'viaRelationship' => 'roles',
        ])
        ->assertForbidden();

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeFalse();
})->with(['attach', 'attach-morphed']);

it('refuses a user attached to a role through the role resource', function (): void {
    $this->actingAs($this->intruder)
        ->postJson("/nova-api/roles/{$this->role->id}/attach-morphed/users?editing=true&editMode=attach", [
            'users' => $this->intruder->id,
            'viaRelationship' => 'users',
        ])
        ->assertForbidden();

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeFalse();
});

it('refuses a role detached through the user resource', function (): void {
    $this->manager->assignRole($this->role);

    $this->actingAs($this->intruder)
        ->deleteJson("/nova-api/roles/detach?viaResource=users&viaResourceId={$this->manager->id}&viaRelationship=roles", [
            'resources' => [$this->role->id],
        ])
        ->assertForbidden();

    $this->actingAs($this->intruder)
        ->deleteJson("/nova-api/users/detach?viaResource=roles&viaResourceId={$this->role->id}&viaRelationship=users", [
            'resources' => [$this->manager->id],
        ])
        ->assertForbidden();

    expect($this->manager->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('refuses a role created, renamed or deleted through the role resource', function (): void {
    $this->actingAs($this->intruder)
        ->postJson('/nova-api/roles', ['name' => 'mine', 'guard_name' => 'web'])
        ->assertForbidden();

    $this->actingAs($this->intruder)
        ->putJson("/nova-api/roles/{$this->role->id}", ['name' => 'renamed', 'guard_name' => 'web'])
        ->assertForbidden();

    $this->actingAs($this->intruder)
        ->deleteJson('/nova-api/roles', ['resources' => [$this->role->id]])
        ->assertForbidden();

    expect(Role::query()->pluck('name')->all())->toBe(['super-admin']);
});

it('lets a user the ability grants attach a role through the user resource', function (): void {
    $target = $this->createUser('Target');

    $this->actingAs($this->manager)
        ->postJson("/nova-api/users/{$target->id}/attach-morphed/roles?editing=true&editMode=attach", [
            'roles' => $this->role->id,
            'viaRelationship' => 'roles',
        ])
        ->assertOk();

    expect($target->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('leaves reads and other resources alone', function (): void {
    $this->actingAs($this->intruder)->getJson('/nova-api/roles')->assertOk();

    $this->actingAs($this->intruder)
        ->putJson("/nova-api/users/{$this->intruder->id}", ['name' => 'Renamed', 'email' => $this->intruder->email])
        ->assertOk();

    expect($this->intruder->fresh()->name)->toBe('Renamed');
});

it('can be switched off', function (): void {
    config()->set('nova-roles-permissions.guard_nova_resources', false);

    $this->actingAs($this->intruder)
        ->postJson("/nova-api/users/{$this->intruder->id}/attach-morphed/roles?editing=true&editMode=attach", [
            'roles' => $this->role->id,
            'viaRelationship' => 'roles',
        ])
        ->assertOk();
});

it('refuses everyone when the ability is not defined', function (): void {
    Gate::define('manageRolesAndPermissions', static fn (): bool => false);

    $this->actingAs($this->manager)
        ->postJson("/nova-api/users/{$this->manager->id}/attach-morphed/roles?editing=true&editMode=attach", [
            'roles' => $this->role->id,
            'viaRelationship' => 'roles',
        ])
        ->assertForbidden();
});

it('refuses an action run on roles', function (): void {
    $this->actingAs($this->intruder)
        ->postJson('/nova-api/roles/action?action=anything', ['resources' => [$this->role->id]])
        ->assertForbidden();
});

/*
 * Nova reads `relatedResource` as a request property, which prefers the input
 * over the route, so the URL alone does not say what is attached.
 */
it('refuses a role resource named in the input over the route', function (string $endpoint, string $in): void {
    $input = ['relatedResource' => 'roles', 'roles' => $this->role->id, 'viaRelationship' => 'roles'];
    $url = "/nova-api/users/{$this->intruder->id}/{$endpoint}/anything?editing=true&editMode=attach";

    $this->actingAs($this->intruder)
        ->postJson($in === 'query' ? $url.'&'.http_build_query($input) : $url, $in === 'query' ? [] : $input)
        ->assertForbidden();

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeFalse();
})->with(['attach', 'attach-morphed'])->with(['body', 'query']);

/*
 * The relation written is the one `viaRelationship` names, whatever resource
 * the request claims to relate.
 */
it('refuses a write through a role relation under another resource name', function (): void {
    $this->actingAs($this->intruder)
        ->postJson("/nova-api/users/{$this->intruder->id}/attach-morphed/users?editing=true&editMode=attach", [
            'users' => $this->role->id,
            'viaRelationship' => 'roles',
        ])
        ->assertForbidden();

    $this->manager->assignRole($this->role);

    $this->actingAs($this->intruder)
        ->deleteJson("/nova-api/users/detach?viaResource=users&viaResourceId={$this->manager->id}&viaRelationship=roles", [
            'resources' => [$this->role->id],
        ])
        ->assertForbidden();

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeFalse()
        ->and($this->manager->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('refuses a write through a role relation registered at runtime', function (): void {
    User::resolveRelationUsing('dynamicRoles', static fn (User $user) => $user->roles());
    $this->manager->assignRole($this->role);

    $attach = fn (User $actor) => $this->actingAs($actor)
        ->postJson("/nova-api/dynamic-users/{$this->intruder->id}/attach-morphed/users?editing=true&editMode=attach", [
            'users' => $this->role->id,
            'viaRelationship' => 'dynamicRoles',
        ]);

    $attach($this->intruder)->assertForbidden();

    $this->actingAs($this->intruder)
        ->deleteJson("/nova-api/dynamic-users/detach?viaResource=dynamic-users&viaResourceId={$this->manager->id}&viaRelationship=dynamicRoles", [
            'resources' => 'all',
        ])
        ->assertForbidden();

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeFalse()
        ->and($this->manager->fresh()->hasRole('super-admin'))->toBeTrue();
});

/*
 * A resolver may read the record, so the relation is taken from the record
 * Nova loads. Nova reads its id from the input over the route.
 */
it('refuses a write through a role relation that depends on the saved record', function (bool $idInInput): void {
    User::resolveRelationUsing('friends', static fn (User $user) => $user->belongsToMany(User::class, 'friends', 'user_id', 'friend_id'));
    User::resolveRelationUsing('dynamicRoles', static fn (User $user) => $user->name === 'Intruder' ? $user->roles() : $user->friends());

    $routeId = $idInInput ? $this->manager->id : $this->intruder->id;

    $this->actingAs($this->intruder)
        ->postJson("/nova-api/dynamic-users/{$routeId}/attach-morphed/users?editing=true&editMode=attach", [
            'users' => $this->role->id,
            'viaRelationship' => 'dynamicRoles',
            ...($idInInput ? ['resourceId' => $this->intruder->id] : []),
        ])
        ->assertForbidden();

    $this->intruder->assignRole($this->role);

    $this->actingAs($this->intruder)
        ->deleteJson("/nova-api/users/detach?viaResource=dynamic-users&viaResourceId={$this->intruder->id}&viaRelationship=dynamicRoles", [
            'resources' => 'all',
        ])
        ->assertForbidden();
})->with(['id in the route' => false, 'id in the input' => true]);

it('leaves a write through an unprotected relation alone', function (): void {
    Schema::create('friends', static function (Blueprint $table): void {
        $table->foreignId('user_id');
        $table->foreignId('friend_id');
    });
    User::resolveRelationUsing('friends', static fn (User $user) => $user->belongsToMany(User::class, 'friends', 'user_id', 'friend_id'));

    $this->actingAs($this->intruder)
        ->postJson("/nova-api/dynamic-users/{$this->intruder->id}/attach/users?editing=true&editMode=attach", [
            'users' => $this->manager->id,
            'viaRelationship' => 'friends',
        ])
        ->assertOk();

    expect($this->intruder->friends()->count())->toBe(1);
});

it('never calls a method that is not a relation', function (): void {
    $this->actingAs($this->intruder)
        ->postJson("/nova-api/users/{$this->intruder->id}/attach/users", ['viaRelationship' => 'delete'])
        ->assertNotFound();
});

it('holds pivot updates from both sides to the ability', function (): void {
    $this->manager->assignRole($this->role);

    $updates = [
        "/nova-api/users/{$this->manager->id}/update-attached/roles/{$this->role->id}" => ['roles' => $this->role->id, 'viaRelationship' => 'roles'],
        "/nova-api/roles/{$this->role->id}/update-attached/users/{$this->manager->id}" => ['users' => $this->manager->id, 'viaRelationship' => 'users'],
    ];

    foreach ($updates as $url => $input) {
        $this->actingAs($this->intruder)->postJson($url.'?editing=true&editMode=update-attached', $input)->assertForbidden();
        $this->actingAs($this->manager)->postJson($url.'?editing=true&editMode=update-attached', $input)->assertOk();
    }
});

it('holds a permission resource to the ability', function (): void {
    $input = ['name' => 'viewThing', 'guard_name' => 'web'];

    $this->actingAs($this->intruder)->postJson('/nova-api/permissions', $input)->assertForbidden();
    expect(Permission::query()->count())->toBe(0);

    $this->actingAs($this->manager)->postJson('/nova-api/permissions', $input)->assertCreated();
    expect(Permission::query()->count())->toBe(1);
});

it('holds a plain model on a Spatie table to the ability', function (string $resource): void {
    $url = "/nova-api/{$resource}/{$this->role->id}";
    $input = ['name' => 'renamed', 'guard_name' => 'web'];

    $this->actingAs($this->intruder)->putJson($url, $input)->assertForbidden();
    expect($this->role->fresh()->name)->toBe('super-admin');

    $this->actingAs($this->manager)->putJson($url, $input)->assertOk();
    expect($this->role->fresh()->name)->toBe('renamed');
})->with(['plain-roles', 'qualified-roles']);

/*
 * Nova's Tag field syncs a relation from the user form, so the request names
 * neither a role resource nor a relation.
 */
it('refuses roles and permissions changed with a Tag field', function (): void {
    $permission = Permission::create(['name' => 'viewThing', 'guard_name' => 'web']);
    $this->manager->assignRole($this->role);
    $tags = static fn (int $id): string => (string) json_encode([['value' => $id]]);
    $as = fn (string $method, string $url, array $input) => $this->actingAs($this->intruder)->json($method, $url, $input);
    $own = ['name' => 'Intruder', 'email' => $this->intruder->email];

    $as('PUT', "/nova-api/tag-users/{$this->intruder->id}", [...$own, 'roles' => $tags($this->role->id)])->assertForbidden();
    $as('PUT', "/nova-api/tag-users/{$this->intruder->id}", [...$own, 'permissions' => $tags($permission->id)])->assertForbidden();
    $as('POST', '/nova-api/tag-users', ['name' => 'New', 'email' => 'new@example.com', 'roles' => $tags($this->role->id)])->assertForbidden();
    // Nova syncs a field missing from the input to an empty list.
    $as('PUT', "/nova-api/tag-users/{$this->manager->id}", ['name' => 'Manager', 'email' => $this->manager->email])->assertForbidden();
    // Nova reads the id of the record from the input over the route.
    $as('PUT', "/nova-api/tag-users/{$this->intruder->id}", [...$own, 'resourceId' => $this->manager->id])->assertForbidden();

    expect($this->intruder->fresh()->roles)->toBeEmpty()
        ->and($this->intruder->fresh()->permissions)->toBeEmpty()
        ->and($this->manager->fresh()->hasRole('super-admin'))->toBeTrue()
        ->and(User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});

it('allows a form with a Tag field that changes no role', function (): void {
    $this->manager->assignRole($this->role);

    $this->actingAs($this->intruder)
        ->putJson("/nova-api/tag-users/{$this->manager->id}", [
            'name' => 'Renamed',
            'email' => $this->manager->email,
            'roles' => json_encode([['value' => $this->role->id]]),
        ])
        ->assertOk();
    $this->actingAs($this->intruder)
        ->postJson('/nova-api/tag-users', ['name' => 'New', 'email' => 'new@example.com'])
        ->assertCreated();

    expect($this->manager->fresh()->name)->toBe('Renamed')
        ->and($this->manager->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('lets a user the ability grants change roles with a Tag field', function (): void {
    $this->actingAs($this->manager)
        ->putJson("/nova-api/tag-users/{$this->intruder->id}", [
            'name' => 'Intruder',
            'email' => $this->intruder->email,
            'roles' => json_encode([['value' => $this->role->id]]),
        ])
        ->assertOk();

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeTrue();
});

it('reads a record id that is not a string or an integer', function (string $id): void {
    User::resolveRelationUsing('friends', static fn (User $user) => $user->belongsToMany(User::class, 'friends', 'user_id', 'friend_id'));
    User::resolveRelationUsing('dynamicRoles', static fn (User $user) => $user->id === (int) json_decode($id) ? $user->roles() : $user->friends());
    $routeId = $this->createUser('Other')->id;

    $this->actingAs($this->intruder)->call(
        'POST',
        "/nova-api/dynamic-users/{$routeId}/attach-morphed/users?editing=true&editMode=attach",
        server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        content: "{\"users\":{$this->role->id},\"viaRelationship\":\"dynamicRoles\",\"resourceId\":{$id}}",
    )->assertForbidden();

    expect(DB::table('model_has_roles')->count())->toBe(0);
})->with(['float' => '2.0', 'boolean' => 'true']);

it('leaves a missing record to Nova', function (): void {
    User::resolveRelationUsing('dynamicRoles', static fn (User $user) => strlen($user->name) > 0 ? $user->roles() : $user->roles());

    $this->actingAs($this->manager)
        ->postJson('/nova-api/dynamic-users/999/attach-morphed/users?editing=true&editMode=attach', [
            'users' => $this->role->id,
            'viaRelationship' => 'dynamicRoles',
        ])
        ->assertNotFound();
});

it('protects the table the role class names', function (): void {
    Schema::rename('roles', 'plain_roles');
    app(PermissionRegistrar::class)->setRoleClass(RenamedTableRole::class);
    Nova::resources([RenamedPlainRoleResource::class]);

    $this->actingAs($this->intruder)
        ->putJson("/nova-api/renamed-plain-roles/{$this->role->id}", ['name' => 'renamed', 'guard_name' => 'web'])
        ->assertForbidden();
});

it('protects a role table reached through a connection prefix', function (): void {
    config()->set('database.connections.prefixed', [...config('database.connections.testing'), 'prefix' => 'tenant_']);
    app(PermissionRegistrar::class)->setRoleClass(PrefixedRole::class);
    Schema::rename('roles', 'tenant_roles');
    Nova::resources([UnprefixedRoleResource::class]);

    $this->actingAs($this->intruder)
        ->putJson("/nova-api/unprefixed-roles/{$this->role->id}", ['name' => 'renamed', 'guard_name' => 'web'])
        ->assertForbidden();

    expect(DB::table('tenant_roles')->value('name'))->toBe('super-admin');
});

/*
 * Another request may change the roles after they are compared and before
 * Nova syncs them. It is played here on the PDO, as another process would
 * write: past this request's own query listeners.
 */
it('does not undo a role change made while the form is saved', function (bool $revoked): void {
    $target = $this->createUser('Target');
    $insert = "insert into model_has_roles (role_id, model_type, model_id) values ({$this->role->id}, '".User::class."', {$target->id})";
    $delete = 'delete from model_has_roles';

    if ($revoked) {
        $target->assignRole($this->role);
    }

    $changed = false;
    User::updating(static function () use (&$changed, $revoked, $insert, $delete): void {
        if (! $changed) {
            $changed = true;
            DB::connection()->getPdo()->exec($revoked ? $delete : $insert);
        }
    });

    $this->actingAs($this->intruder)
        ->putJson("/nova-api/tag-users/{$target->id}", [
            'name' => 'Renamed',
            'email' => $target->email,
            'roles' => json_encode($revoked ? [['value' => $this->role->id]] : []),
        ])
        ->assertForbidden();

    expect($changed)->toBeTrue();
})->with(['a role revoked meanwhile' => true, 'a role granted meanwhile' => false]);

it('refuses pivot writes only while the form is saved', function (): void {
    $this->actingAs($this->intruder)
        ->putJson("/nova-api/tag-users/{$this->intruder->id}", ['name' => 'Renamed', 'email' => $this->intruder->email])
        ->assertOk();

    $this->intruder->assignRole($this->role);
    $this->intruder->removeRole($this->role);
    $this->intruder->assignRole($this->role);

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeTrue();
});

/*
 * Nova 5.12 fails on a list with a type error. The guard refuses it first,
 * so that this does not depend on Nova.
 */
it('refuses a record id sent as a list', function (Closure $id): void {
    $this->actingAs($this->intruder)
        ->putJson('/nova-api/tag-users/999', [
            'resourceId' => $id($this->intruder->id),
            'name' => 'Intruder',
            'email' => $this->intruder->email,
            'roles' => json_encode([['value' => $this->role->id]]),
        ])
        ->assertForbidden();

    $this->actingAs($this->intruder)
        ->deleteJson('/nova-api/users/detach?viaResource=users&viaRelationship=posts', [
            'viaResourceId' => $id($this->manager->id),
            'resources' => 'all',
        ])
        ->assertForbidden();

    expect($this->intruder->fresh()->hasRole('super-admin'))->toBeFalse();
})->with([
    'list' => [static fn (int $id): array => [$id]],
    'text that casts to an id' => [static fn (int $id): array => ["{$id}abc"]],
    'nested' => [static fn (int $id): array => [[$id]]],
]);
