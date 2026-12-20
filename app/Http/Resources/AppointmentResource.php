<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'clinic_id' => $this->clinic_id,
            'patient_id' => $this->patient_id,
            'user_id' => $this->user_id,
            'clinic' => $this->whenLoaded('clinic', fn () => [
                'id' => $this->clinic->id,
                'name' => $this->clinic->name,
            ]),
            'patient' => $this->whenLoaded('patient', fn () => [
                'id' => $this->patient->id,
                'name' => $this->patient->name,
            ]),
            'created_by' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'role' => $this->user->role,
            ]),
            'doctor' => $this->whenLoaded('consultation', function () {
                if (! $this->consultation?->relationLoaded('doctor') || ! $this->consultation->doctor) {
                    return null;
                }

                return [
                    'id' => $this->consultation->doctor->id,
                    'name' => $this->consultation->doctor->name,
                    'specialty' => $this->consultation->doctor->specialty,
                ];
            }),
            'appointment_date' => $this->appointment_date,
            'appointment_time' => $this->appointment_time,
            'consultation_fee' => $this->consultation_fee,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
