<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Events\PermissionCreated;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\Models\Gadget;
use Tests\Fixtures\Models\Widget;
use Tests\Fixtures\User;

const CRUD_PERMISSIONS_URL = '/nova-vendor/nova-roles-permissions/permissions';

beforeEach(function (): void {
    $this->admin = $this->createUser('Admin');
    $this->defineAbility(fn (User $user): bool => $user->is($this->admin));
    config(['nova-roles-permissions.crud.models' => [Widget::class, Gadget::class]]);
});

it('lists the crud abilities and models with missing counts', function (): void {
    $this->actingAs($this->admin)->getJson(CRUD_PERMISSIONS_URL)->assertOk()
        ->assertJsonPath('crud.abilities', ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'forceDelete'])
        ->assertJsonPath('crud.models', [
            ['class' => Gadget::class, 'name' => 'Gadget', 'missing' => 7],
            ['class' => Widget::class, 'name' => 'Widget', 'missing' => 7],
        ]);

    Permission::create(['name' => 'viewWidget', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->getJson(CRUD_PERMISSIONS_URL)->assertOk()
        ->assertJsonPath('crud.models.1.missing', 6);
});

it('creates the crud permissions of a model and reports skipped ones', function (): void {
    Permission::create(['name' => 'viewWidget', 'guard_name' => 'web']);

    $response = $this->actingAs($this->admin)->postJson(CRUD_PERMISSIONS_URL.'/crud', ['model' => Widget::class])
        ->assertCreated()
        ->assertJsonPath('skipped', ['viewWidget']);

    expect($response->json('created'))->toHaveCount(6)->toContain('deleteWidget')
        ->and(Permission::where('guard_name', 'web')->count())->toBe(7);
});

it('dispatches permission created once per created permission', function (): void {
    Event::fake([PermissionCreated::class]);
    Permission::create(['name' => 'viewWidget', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->postJson(CRUD_PERMISSIONS_URL.'/crud', ['model' => Widget::class])->assertCreated();

    Event::assertDispatchedTimes(PermissionCreated::class, 6);
    Event::assertNotDispatched(PermissionCreated::class, fn (PermissionCreated $event): bool => $event->permission->name === 'viewWidget');
});

it('rejects a model that is not offered', function (): void {
    $this->actingAs($this->admin)->postJson(CRUD_PERMISSIONS_URL.'/crud', ['model' => Permission::class])
        ->assertUnprocessable()->assertJsonValidationErrors('model');
    $this->actingAs($this->admin)->postJson(CRUD_PERMISSIONS_URL.'/crud', ['model' => 'Widget'])
        ->assertUnprocessable()->assertJsonValidationErrors('model');
    $this->actingAs($this->admin)->postJson(CRUD_PERMISSIONS_URL.'/crud', [])
        ->assertUnprocessable()->assertJsonValidationErrors('model');

    expect(Permission::count())->toBe(0);
});

it('forbids creating crud permissions when unauthorized', function (): void {
    $this->actingAs($this->createUser('Other'))->postJson(CRUD_PERMISSIONS_URL.'/crud', ['model' => Widget::class])
        ->assertForbidden();

    expect(Permission::count())->toBe(0);
});
