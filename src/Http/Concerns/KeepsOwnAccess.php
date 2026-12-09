<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Concerns;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

trait KeepsOwnAccess
{
    /**
     * Run a write that could take away the actor's own access (a permission
     * sync, a rename, a member removal) in a transaction, and roll it back
     * with a 422 when the actor would no longer pass the Gate. Callers
     * dispatch their events after this returns, so only committed changes
     * are announced.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    protected function keepingOwnAccess(Request $request, Closure $write): mixed
    {
        $actor = $request->user(NovaRolesPermissions::guard());

        try {
            return DB::transaction(function () use ($actor, $write): mixed {
                $result = $write();

                $this->forgetAccessOf($actor);

                abort_unless(
                    NovaRolesPermissions::authorizedFor($actor),
                    422,
                    'This change would remove your own access to roles and permissions.',
                );

                return $result;
            });
        } catch (Throwable $exception) {
            // The check above may have cached the state that was just rolled back.
            $this->forgetAccessOf($actor);

            throw $exception;
        }
    }

    /**
     * Drop the actor's loaded roles and permissions and Spatie's cache, so the
     * next check reads the database.
     */
    private function forgetAccessOf(mixed $actor): void
    {
        if ($actor instanceof Model) {
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
