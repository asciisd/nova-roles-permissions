<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Middleware;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Laravel\Nova\Nova;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nova's own resource endpoints (attach, detach, create, update, delete,
 * actions) write roles and permissions without passing this tool's API, and
 * a resource with no policy lets every signed-in user through them. This
 * holds those writes to the tool's ability as well.
 */
class GuardNovaResourceWrites
{
    /**
     * Where a Nova request names a resource: the route for the resource
     * written and the one related to it, the input for the parent a write
     * goes through.
     */
    private const ROUTE_PARAMETERS = ['resource', 'relatedResource'];

    private const INPUTS = ['viaResource'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            NovaRolesPermissions::config('guard_nova_resources', true)
            && ! $request->isMethodSafe()
            && $this->writesRolesOrPermissions($request)
        ) {
            abort_unless(
                NovaRolesPermissions::authorizedFor($request->user(NovaRolesPermissions::guard())),
                403,
                'Roles and permissions can only be changed by a user allowed to manage them.',
            );
        }

        return $next($request);
    }

    private function writesRolesOrPermissions(Request $request): bool
    {
        $keys = [
            ...array_map(static fn (string $name): mixed => $request->route($name), self::ROUTE_PARAMETERS),
            ...array_map(static fn (string $name): mixed => $request->input($name), self::INPUTS),
        ];

        foreach ($keys as $key) {
            if (is_string($key) && $key !== '' && $this->isRoleOrPermissionResource($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Matched by class and by table, so a host model that maps Spatie's
     * tables without extending its classes is held too.
     */
    private function isRoleOrPermissionResource(string $uriKey): bool
    {
        $resource = Nova::resourceForKey($uriKey);

        if ($resource === null) {
            return false;
        }

        $model = $resource::newModel();

        if (! $model instanceof Model) {
            return false;
        }

        return $model instanceof (NovaRolesPermissions::roleClass())
            || $model instanceof (NovaRolesPermissions::permissionClass())
            || in_array($model->getTable(), array_values((array) config('permission.table_names', [])), true);
    }
}
