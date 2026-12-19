<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Replaces the whole weekly schedule. Weekdays not listed are closed. */
class UpdateOpeningHoursRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'hours' => ['present', 'array', 'max:7'],
            /** ISO weekday: 1 = Monday ... 7 = Sunday. */
            'hours.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'hours.*.opens_at' => ['required', 'date_format:H:i'],
            'hours.*.closes_at' => ['required', 'date_format:H:i'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('hours', []) as $i => $row) {
                    if (is_array($row) && isset($row['opens_at'], $row['closes_at']) && strcmp((string) $row['opens_at'], (string) $row['closes_at']) >= 0) {
                        $validator->errors()->add("hours.{$i}.closes_at", 'Closing time must be after opening time.');
                    }
                }
            },
        ];
    }
}
