<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Requests;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return NovaRolesPermissions::authorizedFor($this->user(NovaRolesPermissions::guard()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:255',
                'regex:'.NovaRolesPermissions::config('permission_name_pattern', '/^[a-z][A-Za-z0-9.\-_]*$/'),
                Rule::unique((string) config('permission.table_names.permissions'), 'name')
                    ->where('guard_name', NovaRolesPermissions::guard()),
            ],
            'group' => ['nullable', 'string', 'max:255'],
        ];
    }
}
