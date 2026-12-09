<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\CrudPermissions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\CountingRegistrar;
use Tests\Fixtures\Models\Gadget;
use Tests\Fixtures\Models\Widget;
use Tests\Fixtures\Other\Widget as OtherWidget;
use Tests\TestCase;

uses(TestCase::class);

const CRUD_ABILITIES = ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'forceDelete'];

it('builds a permission name from an ability and a model', function (): void {
    expect(CrudPermissions::name('delete', Widget::class))->toBe('deleteWidget')
        ->and(CrudPermissions::name('view', 'Widget'))->toBe('viewWidget');
});

it('lists the configured abilities in order', function (): void {
    expect(CrudPermissions::abilities())->toBe(CRUD_ABILITIES);

    config(['nova-roles-permissions.crud.abilities' => ['view', 'update']]);

    expect(CrudPermissions::abilities())->toBe(['view', 'update'])
        ->and(CrudPermissions::namesFor(Widget::class))->toBe(['viewWidget', 'updateWidget']);
});

it('lists every name for a model in ability order', function (): void {
    expect(CrudPermissions::namesFor(Widget::class))->toBe([
        'viewAnyWidget', 'viewWidget', 'createWidget', 'updateWidget',
        'deleteWidget', 'restoreWidget', 'forceDeleteWidget',
    ]);
});

it('offers nothing by default', function (): void {
    expect(CrudPermissions::models())->toBe([]);
});

it('offers configured models de-duplicated and sorted by basename', function (): void {
    config(['nova-roles-permissions.crud.models' => [Widget::class, Gadget::class, Widget::class]]);

    expect(CrudPermissions::models())->toBe([Gadget::class, Widget::class]);
});

it('discovers concrete models and skips abstract ones', function (): void {
    config(['nova-roles-permissions.crud.discover' => [
        'path' => __DIR__.'/../Fixtures/Models',
        'namespace' => 'Tests\\Fixtures\\Models\\',
    ]]);

    expect(CrudPermissions::models())->toBe([Gadget::class, Widget::class]);
});

it('merges discovered and configured models without duplicates', function (): void {
    config([
        'nova-roles-permissions.crud.models' => [Widget::class],
        'nova-roles-permissions.crud.discover' => [
            'path' => __DIR__.'/../Fixtures/Models',
            'namespace' => 'Tests\\Fixtures\\Models',
        ],
    ]);

    expect(CrudPermissions::models())->toBe([Gadget::class, Widget::class]);
});

it('resolves an offered model by class or basename', function (): void {
    config(['nova-roles-permissions.crud.models' => [Widget::class]]);

    expect(CrudPermissions::resolve('Widget'))->toBe(Widget::class)
        ->and(CrudPermissions::resolve(Widget::class))->toBe(Widget::class)
        ->and(CrudPermissions::resolve('Nope'))->toBeNull()
        ->and(CrudPermissions::resolve(Gadget::class))->toBeNull();
});

it('returns null for an ambiguous basename but resolves the full class name', function (): void {
    config(['nova-roles-permissions.crud.models' => [Widget::class, OtherWidget::class]]);

    expect(CrudPermissions::resolve('Widget'))->toBeNull()
        ->and(CrudPermissions::resolve(Widget::class))->toBe(Widget::class)
        ->and(CrudPermissions::resolve(OtherWidget::class))->toBe(OtherWidget::class);
});

it('falls back to the default abilities for a crud block without abilities', function (): void {
    config(['nova-roles-permissions.crud' => ['models' => [Widget::class]]]);

    $result = CrudPermissions::create(Widget::class);

    expect(CrudPermissions::abilities())->toBe(CRUD_ABILITIES)
        ->and($result['created'])->toHaveCount(7);
});

it('falls back to the default abilities when they are null, empty or malformed', function (mixed $value): void {
    config(['nova-roles-permissions.crud.abilities' => $value]);

    expect(CrudPermissions::abilities())->toBe(CRUD_ABILITIES);
})->with([[null], [[]], ['view'], [[['view']]], [['view', '']]]);

it('creates missing permissions once on the configured guard', function (): void {
    config(['nova-roles-permissions.guard' => 'api']);
    $class = NovaRolesPermissions::permissionClass();

    $first = CrudPermissions::create(Widget::class);
    $second = CrudPermissions::create(Widget::class);

    expect($first)->toBe(['created' => CrudPermissions::namesFor(Widget::class), 'skipped' => []])
        ->and($second)->toBe(['created' => [], 'skipped' => CrudPermissions::namesFor(Widget::class)])
        ->and($class::query()->where('guard_name', 'api')->count())->toBe(7)
        ->and($class::query()->where('guard_name', '!=', 'api')->count())->toBe(0);
});

it('only creates the names that are missing', function (): void {
    $class = NovaRolesPermissions::permissionClass();
    $class::query()->create(['name' => 'viewWidget', 'guard_name' => NovaRolesPermissions::guard()]);

    $result = CrudPermissions::create(Widget::class);

    expect($result['skipped'])->toBe(['viewWidget'])
        ->and($result['created'])->toHaveCount(6);
});

it('stores the model basename as group only when the column exists', function (): void {
    $class = NovaRolesPermissions::permissionClass();

    CrudPermissions::create(Widget::class);
    expect($class::query()->count())->toBe(7);

    Schema::table('permissions', static function (Blueprint $table): void {
        $table->string('group')->nullable();
    });

    CrudPermissions::create(Gadget::class);

    expect($class::query()->where('name', 'viewGadget')->value('group'))->toBe('Gadget')
        ->and($class::query()->where('name', 'viewWidget')->value('group'))->toBeNull();
});

it('flushes the permission cache once', function (): void {
    $registrar = new CountingRegistrar(app('cache'));
    app()->instance(PermissionRegistrar::class, $registrar);

    CrudPermissions::create(Widget::class);
    expect($registrar->forgotten)->toBeGreaterThan(0);

    // Nothing left to create, so Spatie's model events stay silent.
    $registrar->forgotten = 0;
    CrudPermissions::create(Widget::class);

    expect($registrar->forgotten)->toBe(1);
});
