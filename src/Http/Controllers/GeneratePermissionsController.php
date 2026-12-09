<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Controllers;

use Asciisd\NovaRolesPermissions\Events\PermissionsGenerated;
use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\PermissionRegistrar;

class GeneratePermissionsController
{
    /**
     * Runs the configured command bare: options such as --seed or --fresh
     * could overwrite hand-tuned production roles, so none are ever passed.
     */
    public function __invoke(Request $request, PermissionRegistrar $registrar): JsonResponse
    {
        abort_unless(NovaRolesPermissions::authorizedFor($request->user(NovaRolesPermissions::guard())), 403);

        $command = NovaRolesPermissions::config('generate_command');

        abort_unless(is_string($command) && $command !== '', 404);

        Artisan::call($command);
        $output = Artisan::output();

        $registrar->forgetCachedPermissions();
        PermissionsGenerated::dispatch($request->user(NovaRolesPermissions::guard()), $output);

        return response()->json(['output' => $output]);
    }
}
