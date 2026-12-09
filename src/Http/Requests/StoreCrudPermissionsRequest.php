<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Requests;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Asciisd\NovaRolesPermissions\Support\CrudPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCrudPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return NovaRolesPermissions::authorizedFor($this->user(NovaRolesPermissions::guard()));
    }

    /**
     * Only a fully qualified class-string is accepted, so a shared basename
     * can never be ambiguous here.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'model' => ['required', 'string', Rule::in(CrudPermissions::models())],
        ];
    }
}
