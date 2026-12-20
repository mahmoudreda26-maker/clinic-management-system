<?php

namespace App\Http\Requests\Consultation;

use Illuminate\Foundation\Http\FormRequest;

class UpdateConsultationRequest extends FormRequest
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
            'diagnosis' => ['sometimes', 'required', 'string', 'not_regex:/^\s*$/u', 'max:10000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'clinic_id' => ['prohibited'],
            'appointment_id' => ['prohibited'],
            'patient_id' => ['prohibited'],
            'doctor_id' => ['prohibited'],
        ];
    }
}
