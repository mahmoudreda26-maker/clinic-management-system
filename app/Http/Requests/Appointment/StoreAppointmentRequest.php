<?php

namespace App\Http\Requests\Appointment;

use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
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
                'required',
                'uuid',
                Rule::exists('patients', 'id')->where(fn ($query) => $query->where('clinic_id', $clinicId)),
            ],
            'user_id' => ['prohibited'],
            'clinic_id' => ['prohibited'],
            'appointment_date' => ['required', 'date', 'after_or_equal:today'],
            'appointment_time' => ['required', 'date_format:H:i'],
            'consultation_fee' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'status' => ['sometimes', 'required', Rule::in(['pending', 'checked_in', 'in_consultation', 'cancelled'])],
        ];
    }
}
