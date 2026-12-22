<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\BelongsToMany;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\MorphToMany;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Tests\Fixtures\User;

/**
 * Exposes a role relation registered with `resolveRelationUsing()`, next to a
 * relation to users: with it, Nova accepts `users` as the related resource of a
 * write that goes through the role relation.
 */
class DynamicUserResource extends Resource
{
    /** @var class-string<User> */
    public static $model = User::class;

    public static function uriKey(): string
    {
        return 'dynamic-users';
    }

    /**
     * @return array<int, mixed>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make(),
            BelongsToMany::make('Friends', 'friends', UserResource::class),
            MorphToMany::make('Dynamic Roles', 'dynamicRoles', RoleResource::class),
        ];
    }
}
