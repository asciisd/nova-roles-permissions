<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Events\PermissionCreated;
use Asciisd\NovaRolesPermissions\Events\PermissionsGenerated;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\CountingRegistrar;
use Tests\Fixtures\FailingCommand;
use Tests\Fixtures\PrintDoneCommand;
use Tests\Fixtures\ThrowingCommand;
use Tests\Fixtures\User;

const PERMISSIONS_URL = '/nova-vendor/nova-roles-permissions/permissions';

beforeEach(function (): void {
    $this->admin = $this->createUser('Admin');
    $this->defineAbility(fn (User $user): bool => $user->is($this->admin));
});

it('lists permission groups and the generate command', function (): void {
    Permission::create(['name' => 'posts.view', 'guard_name' => 'web']);
    config()->set('nova-roles-permissions.generate_command', 'fixture:done');

    $this->actingAs($this->admin)->getJson(PERMISSIONS_URL)->assertOk()
        ->assertJsonCount(1, 'groups')
        ->assertJsonPath('generate_command', 'fixture:done');
});

it('reports whether permissions support a group', function (): void {
    $this->actingAs($this->admin)->getJson(PERMISSIONS_URL)->assertOk()->assertJsonPath('supports_group', false);

    Schema::table('permissions', static function (Blueprint $table): void {
        $table->string('group')->nullable();
    });

    $this->actingAs($this->admin)->getJson(PERMISSIONS_URL)->assertOk()->assertJsonPath('supports_group', true);
});

it('creates a permission', function (): void {
    Event::fake([PermissionCreated::class]);

    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL, ['name' => 'posts.view'])
        ->assertCreated()->assertJsonPath('name', 'posts.view');

    expect(Permission::where('name', 'posts.view')->where('guard_name', 'web')->exists())->toBeTrue();
    Event::assertDispatched(PermissionCreated::class, fn (PermissionCreated $event): bool => $event->permission->name === 'posts.view');
});

it('rejects a name not matching the pattern', function (): void {
    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL, ['name' => 'Bad Name'])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('rejects a duplicate name within the guard', function (): void {
    Permission::create(['name' => 'posts.view', 'guard_name' => 'web']);

    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL, ['name' => 'posts.view'])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('forbids users without the ability', function (): void {
    $this->actingAs($this->createUser('Other'))->postJson(PERMISSIONS_URL, ['name' => 'posts.view'])
        ->assertForbidden();
});

it('ignores group when the table has no group column', function (): void {
    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL, ['name' => 'posts.view', 'group' => 'Posts'])
        ->assertCreated();

    expect(Permission::where('name', 'posts.view')->exists())->toBeTrue();
});

it('stores group when the column exists', function (): void {
    Schema::table('permissions', static function (Blueprint $table): void {
        $table->string('group')->nullable();
    });

    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL, ['name' => 'posts.view', 'group' => 'Posts'])
        ->assertCreated();

    expect(Permission::where('name', 'posts.view')->value('group'))->toBe('Posts');
});

it('404s generate when no command is configured', function (): void {
    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL.'/generate')->assertNotFound();
});

it('runs the configured command', function (): void {
    Event::fake([PermissionsGenerated::class]);
    $this->app[Kernel::class]->registerCommand(new PrintDoneCommand);
    config()->set('nova-roles-permissions.generate_command', 'fixture:done');

    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL.'/generate')
        ->assertOk()->assertJsonPath('output', fn (string $output): bool => str_contains($output, 'done'));

    Event::assertDispatched(PermissionsGenerated::class, fn (PermissionsGenerated $event): bool => str_contains($event->output, 'done'));
});

it('forbids listing permissions without the ability', function (): void {
    $this->actingAs($this->createUser('Other'))->getJson(PERMISSIONS_URL)->assertForbidden();
});

it('forbids generating permissions without the ability', function (): void {
    config()->set('nova-roles-permissions.generate_command', 'fixture:done');

    $this->actingAs($this->createUser('Other'))->postJson(PERMISSIONS_URL.'/generate')->assertForbidden();
});

it('reports a failing command', function (): void {
    Event::fake([PermissionsGenerated::class]);
    $this->app[Kernel::class]->registerCommand(new FailingCommand);
    config()->set('nova-roles-permissions.generate_command', 'fixture:fail');

    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL.'/generate')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The command failed.')
        ->assertJsonPath('output', fn (string $output): bool => str_contains($output, 'partial'));

    Event::assertNotDispatched(PermissionsGenerated::class);
});

it('reports a command that throws', function (): void {
    Event::fake([PermissionsGenerated::class]);
    Exceptions::fake();
    $this->app[Kernel::class]->registerCommand(new ThrowingCommand);
    config()->set('nova-roles-permissions.generate_command', 'fixture:throw');

    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL.'/generate')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The command failed.')
        ->assertJsonPath('output', 'boom');

    Event::assertNotDispatched(PermissionsGenerated::class);
    Exceptions::assertReported(static fn (RuntimeException $exception): bool => $exception->getMessage() === 'boom');
});

it('forgets the permission cache after creating a permission', function (): void {
    $registrar = new CountingRegistrar(app(CacheManager::class));
    $this->app->instance(PermissionRegistrar::class, $registrar);

    // Spatie's model events also flush; require the controller to add one more.
    Permission::create(['name' => 'baseline', 'guard_name' => 'web']);
    $baseline = $registrar->forgotten;
    $registrar->forgotten = 0;

    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL, ['name' => 'posts.view'])->assertCreated();

    expect($registrar->forgotten)->toBe($baseline + 1);
});

it('forgets the permission cache after generating, even when the command fails', function (): void {
    $registrar = new CountingRegistrar(app(CacheManager::class));
    $this->app->instance(PermissionRegistrar::class, $registrar);
    $this->app[Kernel::class]->registerCommand(new PrintDoneCommand);
    $this->app[Kernel::class]->registerCommand(new FailingCommand);

    config()->set('nova-roles-permissions.generate_command', 'fixture:done');
    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL.'/generate')->assertOk();
    expect($registrar->forgotten)->toBe(1);

    config()->set('nova-roles-permissions.generate_command', 'fixture:fail');
    $this->actingAs($this->admin)->postJson(PERMISSIONS_URL.'/generate')->assertUnprocessable();
    expect($registrar->forgotten)->toBe(2);
});
