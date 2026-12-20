<?php

namespace App\Http\Requests\Consultation;

use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConsultationRequest extends FormRequest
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
        $clinicId = app(TenantContext::class)->clinicId();

        return [
            'appointment_id' => [
                'required',
                'uuid',
                Rule::exists('appointments', 'id')
                    ->where(fn ($query) => $query->where('clinic_id', $clinicId)),
            ],
            'diagnosis' => ['required', 'string', 'not_regex:/^\s*$/u', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'clinic_id' => ['prohibited'],
            'patient_id' => ['prohibited'],
            'doctor_id' => ['prohibited'],
        ];
    }
}
