<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Http\Controllers\GeneratePermissionsController;
use Asciisd\NovaRolesPermissions\Http\Controllers\PermissionController;
use Asciisd\NovaRolesPermissions\Http\Controllers\RoleController;
use Asciisd\NovaRolesPermissions\Http\Controllers\RoleMemberController;
use Asciisd\NovaRolesPermissions\Http\Controllers\RolePermissionController;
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
Route::put('roles/{role}', [RoleController::class, 'update'])->whereNumber('role');
Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role');
Route::put('roles/{role}/permissions', [RolePermissionController::class, 'update'])->whereNumber('role');
Route::post('roles/{role}/members', [RoleMemberController::class, 'store'])->whereNumber('role');
Route::delete('roles/{role}/members/{user}', [RoleMemberController::class, 'destroy'])->whereNumber(['role', 'user']);
Route::get('permissions', [PermissionController::class, 'index']);
Route::post('permissions', [PermissionController::class, 'store']);
Route::post('permissions/crud', [PermissionController::class, 'storeCrud']);
Route::post('permissions/generate', GeneratePermissionsController::class);
