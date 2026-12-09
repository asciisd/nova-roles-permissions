<?php

declare(strict_types=1);

namespace Asciisd\NovaRolesPermissions\Http\Requests;

use Asciisd\NovaRolesPermissions\NovaRolesPermissions;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreRoleMemberRequest extends FormRequest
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
            'user_id' => [
                'required', 'integer',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $key = (new (NovaRolesPermissions::userModel()))->getQualifiedKeyName();

                    if (! NovaRolesPermissions::memberQuery()->where($key, $value)->exists()) {
                        $fail('The selected user is invalid.');
                    }
                },
            ],
        ];
    }
}
