<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Tests\Fixtures\Tables\UnprefixedRole;

class UnprefixedRoleResource extends Resource
{
    /** @var class-string<UnprefixedRole> */
    public static $model = UnprefixedRole::class;

    public static $title = 'name';

    public static function uriKey(): string
    {
        return 'unprefixed-roles';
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
