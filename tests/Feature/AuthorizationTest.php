<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Http\Middleware\Authorize;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Laravel\Nova\Nova;
use Tests\Fixtures\User;

/**
 * Registers a probe route behind the same middleware stack as the package API.
 * The real API routes arrive in later tasks.
 */
function registerApiProbeRoute(): void
{
    Route::middleware([...config('nova.api_middleware', ['nova']), Authorize::class])
        ->get('nova-vendor/nova-roles-permissions/_probe', static fn (): string => 'ok');
}

it('denies everything when the ability is not defined', function (): void {
    registerApiProbeRoute();
    $user = $this->createUser();

    $this->actingAs($user)->getJson('/nova-vendor/nova-roles-permissions/_probe')->assertForbidden();
    $this->actingAs($user)->get('/nova/roles-permissions')->assertForbidden();

    expect(NovaRolesPermissions::authorizedFor($user))->toBeFalse()
        ->and((new NovaRolesPermissions)->authorize(Request::create('/')->setUserResolver(static fn () => $user)))->toBeFalse();
});

it('allows a user the ability grants', function (): void {
    registerApiProbeRoute();
    $allowed = $this->createUser('Allowed');
    $other = $this->createUser('Other');

    $this->defineAbility(static fn (User $user): bool => $user->is($allowed));

    expect(NovaRolesPermissions::authorizedFor($allowed))->toBeTrue()
        ->and(NovaRolesPermissions::authorizedFor($other))->toBeFalse()
        ->and(NovaRolesPermissions::authorizedFor(null))->toBeFalse();

    $this->actingAs($allowed)->getJson('/nova-vendor/nova-roles-permissions/_probe')->assertOk();
    $this->actingAs($other)->getJson('/nova-vendor/nova-roles-permissions/_probe')->assertForbidden();

    $this->withoutMix();
    $this->actingAs($allowed)->get('/nova/roles-permissions')
        ->assertOk()
        ->assertInertia(static fn (AssertableInertia $page) => $page->component('NovaRolesPermissions', false));
    $this->actingAs($other)->get('/nova/roles-permissions')->assertForbidden();
});

it('checks the user of the configured guard', function (): void {
    registerApiProbeRoute();
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
    config()->set('nova-roles-permissions.guard', 'admin');
    $user = $this->createUser();

    $this->defineAbility(static fn (User $user): bool => true);

    $this->actingAs($user, 'web')->getJson('/nova-vendor/nova-roles-permissions/_probe')->assertForbidden();
    $this->actingAs($user, 'admin')->getJson('/nova-vendor/nova-roles-permissions/_probe')->assertOk();
});

it('uses the configured guard and user model', function (): void {
    config()->set('nova-roles-permissions.guard', 'web');
    config()->set('nova-roles-permissions.user_model', null);

    expect(NovaRolesPermissions::guard())->toBe('web')
        ->and(NovaRolesPermissions::userModel())->toBe(User::class);
});

it('falls back to the default guard when none is configured', function (): void {
    config()->set('nova-roles-permissions.guard', null);

    expect(NovaRolesPermissions::guard())->toBe('web');
});

it("falls back to Nova's guard before the default guard", function (): void {
    config()->set('nova-roles-permissions.guard', null);
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
    config()->set('nova.guard', 'admin');

    expect(NovaRolesPermissions::guard())->toBe('admin');
});

it('honours canSee on top of the Gate', function (): void {
    $user = $this->createUser();
    $this->defineAbility(static fn (User $user): bool => true);
    $request = Request::create('/')->setUserResolver(static fn () => $user);

    expect((new NovaRolesPermissions)->authorize($request))->toBeTrue()
        ->and((new NovaRolesPermissions)->canSee(static fn (): bool => false)->authorize($request))->toBeFalse();
});

it('explains a missing user model', function (): void {
    config()->set('nova-roles-permissions.user_model', null);
    config()->set('auth.guards.web', ['driver' => 'token']);

    NovaRolesPermissions::userModel();
})->throws(RuntimeException::class, 'nova-roles-permissions.user_model');

it("applies Nova's viewNova check to the page", function (): void {
    $this->defineAbility(static fn (User $user): bool => true);
    Nova::auth(static fn (): bool => false);
    $this->withoutMix();

    $this->actingAs($this->createUser())->get('/nova/roles-permissions')->assertForbidden();
});
