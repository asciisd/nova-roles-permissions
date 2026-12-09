<?php

declare(strict_types=1);

use Spatie\Permission\Models\Permission;
use Tests\Fixtures\Models\Gadget;
use Tests\Fixtures\Models\Widget;
use Tests\Fixtures\Other\Widget as OtherWidget;

beforeEach(function (): void {
    config(['nova-roles-permissions.crud.models' => [Widget::class, Gadget::class]]);
});

it('creates permissions for a model named by basename', function (): void {
    $this->artisan('nova-roles-permissions:crud', ['models' => ['Widget']])
        ->expectsOutput('Widget: created 7, skipped 0')
        ->assertExitCode(0);

    expect(Permission::where('name', 'viewAnyWidget')->exists())->toBeTrue()
        ->and(Permission::count())->toBe(7);
});

it('creates permissions for a model named by class', function (): void {
    $this->artisan('nova-roles-permissions:crud', ['models' => [Gadget::class]])
        ->expectsOutput('Gadget: created 7, skipped 0')
        ->assertExitCode(0);
});

it('creates permissions for every offered model with --all', function (): void {
    $this->artisan('nova-roles-permissions:crud', ['--all' => true])
        ->expectsOutput('Gadget: created 7, skipped 0')
        ->expectsOutput('Widget: created 7, skipped 0')
        ->assertExitCode(0);

    expect(Permission::count())->toBe(14);
});

it('is idempotent', function (): void {
    $this->artisan('nova-roles-permissions:crud', ['models' => ['Widget']])->assertExitCode(0);
    $this->artisan('nova-roles-permissions:crud', ['models' => ['Widget']])
        ->expectsOutput('Widget: created 0, skipped 7')
        ->assertExitCode(0);

    expect(Permission::count())->toBe(7);
});

it('fails on an unknown model and creates nothing', function (): void {
    $this->artisan('nova-roles-permissions:crud', ['models' => ['Widget', 'Nope']])
        ->expectsOutputToContain('Nope')
        ->assertExitCode(1);

    expect(Permission::count())->toBe(0);
});

it('fails with a usage hint when given no models and no --all', function (): void {
    $this->artisan('nova-roles-permissions:crud')
        ->expectsOutputToContain('--all')
        ->assertExitCode(1);
});

it('refuses an ambiguous basename and asks for the class', function (): void {
    config(['nova-roles-permissions.crud.models' => [Widget::class, OtherWidget::class]]);

    $this->artisan('nova-roles-permissions:crud', ['models' => ['Widget']])
        ->expectsOutputToContain(Widget::class)
        ->expectsOutputToContain(OtherWidget::class)
        ->assertExitCode(1);

    expect(Permission::count())->toBe(0);

    $this->artisan('nova-roles-permissions:crud', ['models' => [OtherWidget::class]])->assertExitCode(0);
});

it('refuses --all when basenames collide and creates nothing', function (): void {
    config(['nova-roles-permissions.crud.models' => [Widget::class, OtherWidget::class, Gadget::class]]);

    $this->artisan('nova-roles-permissions:crud', ['--all' => true])
        ->expectsOutputToContain('Widget')
        ->expectsOutputToContain(OtherWidget::class)
        ->expectsOutputToContain('explicitly')
        ->assertExitCode(1);

    expect(Permission::count())->toBe(0);
});

it('notes when --all has no offered models', function (): void {
    config(['nova-roles-permissions.crud.models' => []]);

    $this->artisan('nova-roles-permissions:crud', ['--all' => true])
        ->expectsOutput('No models are offered for CRUD permissions.')
        ->assertExitCode(0);
});
