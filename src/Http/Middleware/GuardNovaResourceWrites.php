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
use Laravel\Nova\Fields\Tag;
use Laravel\Nova\Http\Controllers\ResourceStoreController;
use Laravel\Nova\Http\Controllers\ResourceUpdateController;
use Laravel\Nova\Http\Requests\CreateResourceRequest;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Http\Requests\UpdateResourceRequest;
use Laravel\Nova\Nova;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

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
            && $this->needsAbility($request)
        ) {
            abort(403, 'Roles and permissions can only be changed by a user allowed to manage them.');
        }

        return $next($request);
    }

    /**
     * Asked only of a user the ability does not grant.
     */
    private function needsAbility(Request $request): bool
    {
        return ! NovaRolesPermissions::authorizedFor($request->user(NovaRolesPermissions::guard()))
            && ($this->writesRolesOrPermissions($request) || $this->changesProtectedTags($request));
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
     * @return array<int, bool|float|int|string>
     */
    private function valuesOf(Request $request, string $name): array
    {
        // Both are kept even when they look equal: `true` is record 1 to Nova.
        return array_values(array_filter([$request->route($name), $request->input($name)], is_scalar(...)));
    }

    /**
     * Nova writes through the relation the request names, even when the
     * related resource it names is another one. The relation is taken from
     * the saved record, as Nova takes it, because a relation may depend on
     * the record's attributes; an empty model stands in when there is none.
     *
     * @param  class-string<\Laravel\Nova\Resource>  $resource
     * @param  array<int, bool|float|int|string>  $ids
     */
    private function relationIsProtected(Request $request, string $resource, Model $model, array $ids, string $relationship): bool
    {
        $records = $this->records($model, $ids);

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
            } catch (Throwable) {
                // A relation that cannot be read cannot be cleared either.
                return true;
            }

            if ($this->isProtectedRelation($relation)) {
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
     * The records Nova may load for these ids. Looked up one by one, as Nova
     * does, because a list of ids is cast to integers.
     *
     * @param  array<int, bool|float|int|string>  $ids
     * @return array<int, Model>
     */
    private function records(Model $model, array $ids): array
    {
        return array_values(array_filter(array_map(
            static fn (bool|float|int|string $id): ?Model => $model->newQueryWithoutScopes()->whereKey($id)->first(),
            $ids,
        )));
    }

    /**
     * Nova's Tag field syncs a relation while a form is saved, so neither the
     * related resource nor the relation is named in the request. Only a
     * change is refused: a form that posts the current roles back is fine.
     */
    private function changesProtectedTags(Request $request): bool
    {
        $controller = $request->route()?->getControllerClass();
        $creates = $controller === ResourceStoreController::class;

        if (! $creates && $controller !== ResourceUpdateController::class) {
            return false;
        }

        $resource = Nova::resourceForKey((string) $request->route('resource'));
        $model = $resource === null ? null : $resource::newModel();

        if (! $model instanceof Model) {
            return false;
        }

        $novaRequest = $creates ? CreateResourceRequest::createFrom($request) : UpdateResourceRequest::createFrom($request);

        foreach ($creates ? [$model] : $this->records($model, $this->valuesOf($request, 'resourceId')) as $record) {
            $form = new $resource($record);

            // The fields Nova fills, narrowed in the same way.
            $tags = ($creates ? $form->creationFields($novaRequest) : $form->updateFields($novaRequest))
                ->applyDependsOn($novaRequest)
                ->withoutReadonly($novaRequest)
                ->withoutUnfillable()
                ->whereInstanceOf(Tag::class);

            foreach ($tags as $tag) {
                $relation = $record->{$tag->attribute}();

                if (
                    $this->isProtectedRelation($relation)
                    && $this->postedTags($request, $tag->attribute) !== ($creates ? [] : $this->sorted($relation->allRelatedIds()->all()))
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Read as Nova's Tag field reads it: a missing value is an empty list.
     *
     * @return array<int, string>
     */
    private function postedTags(Request $request, string $attribute): array
    {
        $value = $request->filled($attribute) ? $request->input($attribute) : '[]';
        $tags = is_string($value) ? json_decode($value, true) : $value;

        return $this->sorted(collect(is_array($tags) ? $tags : [$tags])->pluck('value')->filter()->all());
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<int, string>
     */
    private function sorted(array $ids): array
    {
        $ids = array_unique(array_map(
            static fn (mixed $id): string => is_scalar($id) ? (string) $id : (string) json_encode($id),
            $ids,
        ));
        sort($ids, SORT_STRING);

        return $ids;
    }

    private function isProtectedRelation(mixed $relation): bool
    {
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

        $protected = [
            ...array_values((array) config('permission.table_names', [])),
            (new (NovaRolesPermissions::roleClass()))->getTable(),
            (new (NovaRolesPermissions::permissionClass()))->getTable(),
        ];

        return in_array($name($table), array_map($name, $protected), true);
    }
}
