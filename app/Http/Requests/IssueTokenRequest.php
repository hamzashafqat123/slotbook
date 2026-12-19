<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueTokenRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            /** Label for the token, e.g. "dashboard". */
            'device_name' => ['nullable', 'string', 'max:60'],
        ];
    }
}
