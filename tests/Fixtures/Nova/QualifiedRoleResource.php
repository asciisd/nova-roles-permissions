<?php

declare(strict_types=1);

namespace Tests\Fixtures\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;
use Tests\Fixtures\Tables\QualifiedRole;

class QualifiedRoleResource extends Resource
{
    /** @var class-string<QualifiedRole> */
    public static $model = QualifiedRole::class;

    public static $title = 'name';

    public static function uriKey(): string
    {
        return 'qualified-roles';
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
