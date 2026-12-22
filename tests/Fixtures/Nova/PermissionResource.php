<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Spatie\Permission\Models\Permission;

class PermissionResource extends Resource
{
    /** @var class-string<Permission> */
    public static $model = Permission::class;

    public static $title = 'name';

    public static function uriKey(): string
    {
        return 'permissions';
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
        ];
    }
}
