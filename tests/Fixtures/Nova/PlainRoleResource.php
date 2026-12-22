<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Tests\Fixtures\Tables\PlainRole;

class PlainRoleResource extends Resource
{
    /** @var class-string<PlainRole> */
    public static $model = PlainRole::class;

    public static $title = 'name';

    public static function uriKey(): string
    {
        return 'plain-roles';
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
