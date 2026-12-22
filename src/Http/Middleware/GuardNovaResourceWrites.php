<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Middleware;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\ProtectedTables;
use Asciisd\NovaRolesPermissions\Support\RefusedPivotWrites;
use BadMethodCallException;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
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
    private const REFUSAL = 'Roles and permissions can only be changed by a user allowed to manage them.';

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
            ! NovaRolesPermissions::config('guard_nova_resources', true)
            || $request->isMethodSafe()
            || NovaRolesPermissions::authorizedFor($request->user(NovaRolesPermissions::guard()))
        ) {
            return $next($request);
        }

        abort_if($this->hidesRecord($request) || $this->writesRolesOrPermissions($request), 403, self::REFUSAL);

        $unchanged = $this->unchangedTagRelations($request);

        return $unchanged === [] ? $next($request) : RefusedPivotWrites::during($unchanged, static fn (): Response => $next($request));
    }

    /**
     * An id that is a list names no single record to check. Nova 5.12 fails on
     * one with a type error; refusing it here does not rely on that.
     */
    private function hidesRecord(Request $request): bool
    {
        $input = $request->all();

        foreach (array_filter(self::RESOURCE_NAMES) as $idName) {
            if (isset($input[$idName]) && ! is_scalar($input[$idName])) {
                return true;
            }
        }

        return false;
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
     * The relations of a saved record that stay as they are are returned, to
     * be held to that until the form is saved.
     *
     * @return array<int, BelongsToMany>
     */
    private function unchangedTagRelations(Request $request): array
    {
        $controller = $request->route()?->getControllerClass();
        $creates = $controller === ResourceStoreController::class;

        if (! $creates && $controller !== ResourceUpdateController::class) {
            return [];
        }

        $resource = Nova::resourceForKey((string) $request->route('resource'));
        $model = $resource === null ? null : $resource::newModel();

        if (! $model instanceof Model) {
            return [];
        }

        $novaRequest = $creates ? CreateResourceRequest::createFrom($request) : UpdateResourceRequest::createFrom($request);

        $unchanged = [];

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

                if (! $this->isProtectedRelation($relation)) {
                    continue;
                }

                $current = $creates ? [] : $this->sorted($relation->allRelatedIds()->all());

                abort_if($this->postedTags($request, $tag->attribute) !== $current, 403, self::REFUSAL);

                // A record that is only being created has no roles to lose.
                if (! $creates) {
                    $unchanged[] = $relation;
                }
            }
        }

        return $unchanged;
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
            || ($relation instanceof BelongsToMany && (
                ProtectedTables::contains($relation->getTable(), $relation->getRelated()->getConnection())
                || ProtectedTables::contains($relation->getTable(), $relation->getParent()->getConnection())
            ))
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
            || ProtectedTables::contains($model->getTable(), $model->getConnection());
    }
}
