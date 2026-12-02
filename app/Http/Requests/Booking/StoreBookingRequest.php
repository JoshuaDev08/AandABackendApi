<?php

namespace App\Http\Requests\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'location_id' => [
                'required',
                'integer',
                Rule::exists('locations', 'id')->where('is_active', true),
            ],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],

            // MVP: one room type, with one occupancy entry per room.
            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'room_count' => ['required', 'integer', 'min:1', 'max:10'],
            'room_guests' => [
                'required',
                'array',
                'min:1',
                'size:' . $this->input('room_count', 0),
            ],
            'room_guests.*.adults' => ['required', 'integer', 'min:1', 'max:30'],
            'room_guests.*.children' => ['sometimes', 'integer', 'min:0', 'max:30'],

            'primary_guest.first_name' => ['required', 'string', 'max:100'],
            'primary_guest.last_name' => ['required', 'string', 'max:100'],
            'primary_guest.email' => ['required', 'email', 'max:255'],
            'primary_guest.phone' => ['nullable', 'string', 'max:30'],

            'additional_guests' => ['sometimes', 'array'],
            'additional_guests.*.first_name' => ['required', 'string', 'max:100'],
            'additional_guests.*.last_name' => ['required', 'string', 'max:100'],
            'additional_guests.*.email' => ['nullable', 'email', 'max:255'],
            'additional_guests.*.phone' => ['nullable', 'string', 'max:30'],

            'special_requests' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
