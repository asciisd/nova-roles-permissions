<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\MorphToMany;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Spatie\Permission\Models\Role;

class RoleResource extends Resource
{
    /** @var class-string<Role> */
    public static $model = Role::class;

    public static $title = 'name';

    public static function uriKey(): string
    {
        return 'roles';
    }

    /**
     * @return array<int, mixed>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make(),
            Text::make('Name'),
            Text::make('Guard Name'),
            MorphToMany::make('Users', 'users', UserResource::class),
        ];
    }
}
