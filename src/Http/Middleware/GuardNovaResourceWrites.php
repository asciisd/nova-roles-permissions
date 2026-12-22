<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Middleware;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use BadMethodCallException;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Nova;
use Laravel\Nova\Resource;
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
     * The names under which a Nova request gives a resource. Each is read
     * from the route and from the input: Nova reads most of them as request
     * properties, where the input wins over the route.
     */
    private const RESOURCE_NAMES = ['resource', 'relatedResource', 'viaResource'];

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
        $relationship = $request->input('viaRelationship');

        foreach ($this->resourcesNamedBy($request) as $resource) {
            $model = $resource::newModel();

            if (! $model instanceof Model) {
                continue;
            }

            if ($this->isProtected($model)) {
                return true;
            }

            if (is_string($relationship) && $this->relationIsProtected($request, $resource, $model, $relationship)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, class-string<\Laravel\Nova\Resource>>
     */
    private function resourcesNamedBy(Request $request): array
    {
        $resources = [];

        foreach (self::RESOURCE_NAMES as $name) {
            foreach ([$request->route($name), $request->input($name)] as $uriKey) {
                if (is_string($uriKey) && ($resource = Nova::resourceForKey($uriKey)) !== null) {
                    $resources[] = $resource;
                }
            }
        }

        return array_values(array_unique($resources));
    }

    /**
     * Nova writes through the relation the request names, even when the
     * related resource it names is another one. The relation is only called
     * once Nova's own check accepts it, so a request cannot call any other
     * method of the model.
     *
     * @param  class-string<\Laravel\Nova\Resource>  $resource
     */
    private function relationIsProtected(Request $request, string $resource, Model $model, string $relationship): bool
    {
        if (! (new $resource($model))->hasRelatableFieldOrRelationship(NovaRequest::createFrom($request), $relationship)) {
            return false;
        }

        // Called as Nova calls it, so relations that are not declared methods
        // (`resolveRelationUsing()`) are found too.
        try {
            $relation = $model->{$relationship}();
        } catch (BadMethodCallException) {
            return false;
        }

        return $relation instanceof Relation && (
            $this->isProtected($relation->getRelated())
            || ($relation instanceof BelongsToMany && $this->isProtectedTable($relation->getTable()))
        );
    }

    /**
     * Matched by class and by table, so a host model that maps Spatie's
     * tables without extending its classes is held too.
     */
    private function isProtected(Model $model): bool
    {
        return $model instanceof (NovaRolesPermissions::roleClass())
            || $model instanceof (NovaRolesPermissions::permissionClass())
            || $this->isProtectedTable($model->getTable());
    }

    /**
     * Compared without the schema, so `main.roles` is `roles`. The connection
     * is ignored on purpose: two connections can reach the same database, and
     * refusing too much is the safe mistake here.
     */
    private function isProtectedTable(string $table): bool
    {
        $name = static fn (string $table): string => Str::lower(Str::afterLast($table, '.'));

        return in_array($name($table), array_map($name, array_values((array) config('permission.table_names', []))), true);
    }
}
