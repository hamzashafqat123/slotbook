<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\NewBooking;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('active', true)],
            /** Specific staff member. Omit to let SlotBook pick any free one. */
            'staff_member_id' => ['nullable', 'integer', 'exists:staff_members,id'],
            /** Slot start as ISO 8601 with offset, e.g. 2026-03-02T10:00:00Z (use a `start` value from availability). */
            'start_at' => ['required', 'date', 'regex:/(Z|[+-]\d{2}:?\d{2})$/'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email', 'max:190'],
            'customer_phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +().-]{6,32}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_at.regex' => 'The start at must include a timezone offset, e.g. 2026-03-02T10:00:00Z.',
        ];
    }

    public function toNewBooking(): NewBooking
    {
        return new NewBooking(
            serviceId: $this->integer('service_id'),
            staffMemberId: $this->filled('staff_member_id') ? $this->integer('staff_member_id') : null,
            startAt: CarbonImmutable::parse($this->string('start_at')->toString())->utc(),
            customerName: $this->string('customer_name')->trim()->toString(),
            customerEmail: $this->string('customer_email')->trim()->lower()->toString(),
            customerPhone: $this->filled('customer_phone') ? $this->string('customer_phone')->trim()->toString() : null,
        );
    }
}
