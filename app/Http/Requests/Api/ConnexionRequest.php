<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ConnexionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'telephone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
            'appareil' => ['nullable', 'string', 'max:100'],
        ];
    }
}
