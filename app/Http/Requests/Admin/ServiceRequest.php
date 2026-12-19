<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or partially update (PATCH) a service. */
class ServiceRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $businessId = $this->user()->business_id;

        return [
            'name' => [$required, 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'duration_minutes' => [$required, 'integer', 'min:5', 'max:480'],
            /** Price in minor units (pence). */
            'price_cents' => [$required, 'integer', 'min:0', 'max:10000000'],
            'active' => ['sometimes', 'boolean'],
            /** Staff who perform the service. Empty array = shared business calendar. */
            'staff_member_ids' => ['sometimes', 'array'],
            'staff_member_ids.*' => ['integer', 'distinct', Rule::exists('staff_members', 'id')->where('business_id', $businessId)],
        ];
    }
}
