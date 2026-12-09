<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Requests;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SyncRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return NovaRolesPermissions::authorizedFor($this->user(NovaRolesPermissions::guard()));
    }

    /**
     * One lookup against the whole list: an exists rule on permissions.* would
     * run a query per name, and a role can hold every permission.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_array($value)) {
                    return;
                }

                $known = NovaRolesPermissions::permissionClass()::query()
                    ->where('guard_name', NovaRolesPermissions::guard())
                    ->pluck('name')
                    ->all();

                if (array_diff(array_filter($value, 'is_string'), $known) !== []) {
                    $fail('One or more permissions do not exist.');
                }
            }],
            'permissions.*' => ['string'],
        ];
    }
}
