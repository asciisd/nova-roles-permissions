<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Tag;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Tests\Fixtures\User;

/**
 * Edits roles and permissions on the user form itself, with Nova's Tag field.
 */
class TagUserResource extends Resource
{
    /** @var class-string<User> */
    public static $model = User::class;

    public static function uriKey(): string
    {
        return 'tag-users';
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
            Tag::make('Roles', 'roles', RoleResource::class),
            Tag::make('Permissions', 'permissions', PermissionResource::class),
        ];
    }
}
