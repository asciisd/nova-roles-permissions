<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Http\Controllers\RoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tool API routes
|--------------------------------------------------------------------------
|
| Loaded by ToolServiceProvider under the `nova-vendor/nova-roles-permissions`
| prefix, behind Nova's API middleware and the package's Authorize middleware.
|
*/

Route::get('roles', [RoleController::class, 'index']);
Route::post('roles', [RoleController::class, 'store']);
Route::patch('roles/{role}', [RoleController::class, 'update'])->whereNumber('role');
Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role');
