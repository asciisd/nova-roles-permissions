<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Middleware;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class Authorize
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(NovaRolesPermissions::authorizedFor($request->user(NovaRolesPermissions::guard())), 403);

        return $next($request);
    }
}
