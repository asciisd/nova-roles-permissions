<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Requests;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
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
                Rule::unique((string) config('permission.table_names.roles'), 'name')
                    ->where('guard_name', NovaRolesPermissions::guard())
                    ->ignore((int) $this->route('role')),
            ],
        ];
    }
}
