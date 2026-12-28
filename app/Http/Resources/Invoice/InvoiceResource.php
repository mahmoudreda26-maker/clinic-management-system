<?php

namespace App\Http\Resources\Invoice;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'clinic_id' => $this->clinic_id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status,
            'total_amount' => $this->total_amount,
            'clinic' => $this->whenLoaded('clinic', fn() => [
                'id' => $this->clinic->id,
                'name' => $this->clinic->name,
            ]),
            'patient' => $this->whenLoaded('patient', fn() => [
                'id' => $this->patient->id,
                'name' => $this->patient->name,
            ]),
            'doctor' => $this->when(
                $this->appointment?->relationLoaded('consultation')
                    && $this->appointment->consultation?->relationLoaded('doctor'),
                fn() => $this->appointment->consultation?->doctor ? [
                    'id' => $this->appointment->consultation->doctor->id,
                    'name' => $this->appointment->consultation->doctor->name,
                    'specialty' => $this->appointment->consultation->doctor->specialty,
                ] : null
            ),
            'appointment' => $this->whenLoaded('appointment', fn() => [
                'id' => $this->appointment->id,
                'appointment_date' => $this->appointment->appointment_date,
                'appointment_time' => $this->appointment->appointment_time,
                'status' => $this->appointment->status,
            ]),
            'items' => $this->whenLoaded('items', fn() => $this->items->map(fn($item): array => [
                'id' => $item->id,
                'item_type' => $item->item_type,
                'description' => $item->description,
                'amount' => $item->amount,
            ])->values()),
            'created_at' => $this->created_at,
        ];
    }
}
