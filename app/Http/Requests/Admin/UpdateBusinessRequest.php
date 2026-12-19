<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'timezone' => ['sometimes', 'timezone:all'],
            'slot_length_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'buffer_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'booking_window_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'auto_confirm' => ['sometimes', 'boolean'],
        ];
    }
}
