<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\MorphToMany;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Tests\Fixtures\User;

/**
 * A user resource with no policy, as Nova ships it: every signed-in user may
 * attach roles through it.
 */
class UserResource extends Resource
{
    /** @var class-string<User> */
    public static $model = User::class;

    public static $title = 'name';

    public static function uriKey(): string
    {
        return 'users';
    }

    /**
     * @return array<int, mixed>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make(),
            Text::make('Name'),
            Text::make('Email'),
            MorphToMany::make('Roles', 'roles', RoleResource::class),
        ];
    }
}
