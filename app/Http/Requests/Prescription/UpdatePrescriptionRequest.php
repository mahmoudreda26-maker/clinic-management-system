<?php

namespace App\Http\Requests\Prescription;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->role === 'doctor'
            && (bool) $user->is_active;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array'],
            'items.*.id' => ['sometimes', 'required', 'uuid', 'distinct'],
            'items.*.prescription_id' => ['prohibited'],
            'items.*.medication_name' => ['required', 'string', 'max:255'],
            'items.*.dose' => ['required', 'string', 'max:255'],
            'items.*.frequency' => ['required', 'string', 'max:255'],
            'items.*.duration' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'string', 'max:255'],
            'items.*.instructions' => ['nullable', 'string', 'max:10000'],
            'clinic_id' => ['prohibited'],
            'doctor_id' => ['prohibited'],
            'consultation_id' => ['prohibited'],
            'prescription_id' => ['prohibited'],
        ];
    }
}
