<?php

namespace App\Http\Requests\Appointment;

use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        $clinicId = app(TenantContext::class)->clinicId();

        return [
            'patient_id' => [
                'sometimes',
                'required',
                'uuid',
                Rule::exists('patients', 'id')->where(fn ($query) => $query->where('clinic_id', $clinicId)),
            ],
            'user_id' => ['prohibited'],
            'clinic_id' => ['prohibited'],
            'appointment_date' => ['nullable', 'date', 'after_or_equal:today'],
            'appointment_time' => ['nullable', 'date_format:H:i'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'status' => ['sometimes', 'nullable', Rule::in(['pending', 'checked_in', 'in_consultation', 'cancelled'])],
        ];
    }
}
