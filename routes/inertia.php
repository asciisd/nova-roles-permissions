<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/*
 * The component name must match Nova.inertia('NovaRolesPermissions', …) in
 * resources/js/tool.js.
 */
Route::get('/', static function (Request $request): Response {
    abort_unless(NovaRolesPermissions::authorizedFor($request->user(NovaRolesPermissions::guard())), 403);

    return Inertia::render('NovaRolesPermissions');
})->name('nova-roles-permissions');
