<?php

declare(strict_types=1);

use Asciisd\NovaRolesPermissions\Support\ProtectedTables;
use Asciisd\NovaRolesPermissions\Support\RefusedPivotWrites;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('refuses every kind of write to the pivot table', function (Closure $write): void {
    RefusedPivotWrites::during([$this->createUser()->roles()], $write);
})->with([
    'insert' => [static fn () => DB::table('model_has_roles')->insert(['role_id' => 1, 'model_type' => 'x', 'model_id' => 1])],
    'insert or ignore' => [static fn () => DB::table('model_has_roles')->insertOrIgnore(['role_id' => 1, 'model_type' => 'x', 'model_id' => 1])],
    'update' => [static fn () => DB::table('model_has_roles')->update(['role_id' => 2])],
    'delete' => [static fn () => DB::table('model_has_roles')->where('role_id', 1)->delete()],
    'delete with a subquery' => [static fn () => DB::table('model_has_roles')->whereIn('role_id', DB::table('roles')->select('id'))->delete()],
    'delete with a limit' => [static fn () => DB::table('model_has_roles')->limit(1)->delete()],
    'schema-qualified delete' => [static fn () => DB::table('main.model_has_roles')->delete()],
])->throws(HttpException::class);

it('lets reads and writes to other tables pass', function (): void {
    $user = $this->createUser();

    RefusedPivotWrites::during([$user->roles()], static function () use ($user): void {
        DB::table('model_has_roles')->get();
        $user->update(['name' => 'delete from model_has_roles']);
    });

    expect($user->fresh()->name)->toBe('delete from model_has_roles');
});

it('stops refusing after a failure', function (): void {
    $user = $this->createUser();

    try {
        RefusedPivotWrites::during([$user->roles()], static fn () => throw new RuntimeException('failed'));
    } catch (RuntimeException) {
        // Expected.
    }

    expect(DB::table('model_has_roles')->delete())->toBe(0);
});

it('matches a pivot table stored under a prefix', function (): void {
    config()->set('database.connections.prefixed', [...config('database.connections.testing'), 'prefix' => 'tenant_']);

    expect(ProtectedTables::nameInDatabase('model_has_roles', DB::connection('prefixed')))->toBe('tenant_model_has_roles')
        ->and(ProtectedTables::contains('model_has_roles', DB::connection('prefixed')))->toBeTrue()
        ->and(ProtectedTables::contains('tenant_model_has_roles', DB::connection()))->toBeFalse()
        ->and(ProtectedTables::contains('users', DB::connection()))->toBeFalse();
});

it('finds the table a statement writes in every grammar', function (string $sql, string $table): void {
    $pattern = (new ReflectionClassConstant(RefusedPivotWrites::class, 'TARGET'))->getValue();

    expect(preg_match($pattern, $sql, $matches))->toBe(1)
        ->and($matches[1])->toBe($table);
})->with([
    'mysql delete with a join' => ['delete `pivot` from `pivot` inner join `roles` on `a` = `b`', '`pivot`'],
    'mysql insert ignore' => ['insert ignore into `pivot` (`a`) values (?)', '`pivot`'],
    'mysql update with a join' => ['update `pivot` inner join `roles` on `a` = `b` set `c` = ?', '`pivot`'],
    'postgres delete with a join' => ['delete from "app"."pivot" where "ctid" in (select "x" from "roles")', '"app"."pivot"'],
    'sql server delete with a limit' => ['delete top (1) from [pivot] where [a] in (select [id] from [roles])', '[pivot]'],
]);
