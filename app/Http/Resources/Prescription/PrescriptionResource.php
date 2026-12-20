<?php

namespace App\Http\Resources\Prescription;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PrescriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'clinic_id' => $this->clinic_id,
            'consultation_id' => $this->consultation_id,
            'clinic' => $this->whenLoaded('clinic', fn () => [
                'id' => $this->clinic->id,
                'name' => $this->clinic->name,
            ]),
            'consultation' => $this->whenLoaded('consultation', function () {
                $consultation = $this->consultation;

                return [
                    'appointment_id' => $consultation->appointment_id,
                    'patient' => $consultation->relationLoaded('patient') && $consultation->patient ? [
                        'id' => $consultation->patient->id,
                        'name' => $consultation->patient->name,
                    ] : null,
                    'doctor' => $consultation->relationLoaded('doctor') && $consultation->doctor ? [
                        'id' => $consultation->doctor->id,
                        'name' => $consultation->doctor->name,
                        'specialty' => $consultation->doctor->specialty,
                    ] : null,
                    'appointment' => $consultation->relationLoaded('appointment') && $consultation->appointment ? [
                        'id' => $consultation->appointment->id,
                        'appointment_date' => $consultation->appointment->appointment_date,
                        'appointment_time' => $consultation->appointment->appointment_time,
                        'status' => $consultation->appointment->status,
                    ] : null,
                ];
            }),
            'items' => PrescriptionItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
