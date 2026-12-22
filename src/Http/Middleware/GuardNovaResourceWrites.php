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
     * The names under which a Nova request gives a resource, each with the
     * name of the id of the record written through, if it has one. All are
     * read from the route and from the input: Nova reads most of them as
     * request properties, where the input wins over the route.
     */
    private const RESOURCE_NAMES = [
        'resource' => 'resourceId',
        'relatedResource' => null,
        'viaResource' => 'viaResourceId',
    ];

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

        foreach (self::RESOURCE_NAMES as $name => $idName) {
            foreach ($this->valuesOf($request, $name) as $uriKey) {
                $resource = Nova::resourceForKey((string) $uriKey);
                $model = $resource === null ? null : $resource::newModel();

                if (! $model instanceof Model) {
                    continue;
                }

                if ($this->isProtected($model)) {
                    return true;
                }

                if ($idName !== null && is_string($relationship) && $this->relationIsProtected(
                    $request, $resource, $model, $this->valuesOf($request, $idName), $relationship,
                )) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<int, int|string>
     */
    private function valuesOf(Request $request, string $name): array
    {
        return array_values(array_unique(array_filter(
            [$request->route($name), $request->input($name)],
            static fn (mixed $value): bool => is_string($value) || is_int($value),
        )));
    }

    /**
     * Nova writes through the relation the request names, even when the
     * related resource it names is another one. The relation is taken from
     * the saved record, as Nova takes it, because a relation may depend on
     * the record's attributes; an empty model stands in when there is none.
     *
     * @param  class-string<\Laravel\Nova\Resource>  $resource
     * @param  array<int, int|string>  $ids
     */
    private function relationIsProtected(Request $request, string $resource, Model $model, array $ids, string $relationship): bool
    {
        $records = $ids === [] ? [] : $model->newQueryWithoutScopes()->whereKey($ids)->get()->all();

        foreach ($records === [] ? [$model] : $records as $record) {
            // Only called once Nova's own check accepts it, so a request
            // cannot call any other method of the model.
            if (
                ! $this->isRelation($request, $resource, $record, $relationship)
                && ! $this->isRelation($request, $resource, $model, $relationship)
            ) {
                continue;
            }

            // Called as Nova calls it, so relations that are not declared
            // methods (`resolveRelationUsing()`) are found too.
            try {
                $relation = $record->{$relationship}();
            } catch (BadMethodCallException) {
                continue;
            }

            if ($relation instanceof Relation && (
                $this->isProtected($relation->getRelated())
                || ($relation instanceof BelongsToMany && $this->isProtectedTable($relation->getTable()))
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  class-string<\Laravel\Nova\Resource>  $resource
     */
    private function isRelation(Request $request, string $resource, Model $model, string $relationship): bool
    {
        return (new $resource($model))->hasRelatableFieldOrRelationship(NovaRequest::createFrom($request), $relationship);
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
