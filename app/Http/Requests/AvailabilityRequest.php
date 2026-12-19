<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Availability\AvailabilityService;
use App\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AvailabilityRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var Business $business */
        $business = $this->route('business');

        return [
            /** The service to book. Must belong to this business. */
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('business_id', $business->id)->where('active', true)],
            /** Only show slots for this staff member. Omit for "any staff". */
            'staff_member_id' => ['nullable', 'integer', Rule::exists('staff_members', 'id')->where('business_id', $business->id)],
            /** First local date (business timezone), Y-m-d. */
            'from' => ['required', 'date_format:Y-m-d'],
            /** Last local date (inclusive), Y-m-d. Defaults to `from`. At most 31 days after `from`. */
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $from = $this->input('from');
                $to = $this->input('to') ?? $from;
                if ($validator->errors()->hasAny(['from', 'to']) || ! is_string($from) || ! is_string($to)) {
                    return;
                }
                $days = (strtotime($to) - strtotime($from)) / 86400;
                if ($days >= AvailabilityService::MAX_RANGE_DAYS) {
                    $validator->errors()->add('to', 'The range may span at most '.AvailabilityService::MAX_RANGE_DAYS.' days.');
                }
            },
        ];
    }
}
