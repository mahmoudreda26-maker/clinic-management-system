<?php

namespace App\Services\Prescription;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Services\Consultation\ConsultationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PrescriptionService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ConsultationService $consultationService
    ) {}

    public function create(User $doctor, string $consultationId, array $items): Prescription
    {
        $this->consultationService->getForDoctor($doctor, $consultationId);
        $clinicId = $this->tenantContext->clinicId();

        try {
            return DB::transaction(function () use ($doctor, $consultationId, $clinicId, $items): Prescription {
                $consultation = $this->consultationQuery($doctor, $clinicId)
                    ->lockForUpdate()
                    ->findOrFail($consultationId);

                $this->ensureConsultationIsOpen($consultation, $clinicId);

                if ($consultation->prescription()->exists()) {
                    throw new ConflictHttpException(
                        'This consultation already has a prescription.'
                    );
                }

                $prescription = $consultation->prescription()->create([
                    'clinic_id' => $clinicId,
                ]);

                foreach ($items as $item) {
                    $prescription->items()->create($this->itemAttributes($item));
                }

                return $prescription->load($this->resourceRelations($clinicId));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictHttpException(
                'This consultation already has a prescription.',
                $exception
            );
        } catch (QueryException $exception) {
            if ($this->isDuplicatePrescriptionViolation($exception)) {
                throw new ConflictHttpException(
                    'This consultation already has a prescription.',
                    $exception
                );
            }

            throw $exception;
        }
    }

    public function getForConsultation(User $doctor, string $consultationId): Prescription
    {
        $consultation = $this->consultationService->getForDoctor($doctor, $consultationId);

        return Prescription::query()
            ->where('clinic_id', $this->tenantContext->clinicId())
            ->where('consultation_id', $consultation->id)
            ->with($this->resourceRelations($this->tenantContext->clinicId()))
            ->firstOrFail();
    }

    public function update(User $doctor, string $prescriptionId, array $items): Prescription
    {
        $clinicId = $this->tenantContext->clinicId();
        $existingPrescription = Prescription::query()
            ->where('clinic_id', $clinicId)
            ->findOrFail($prescriptionId);

        $this->consultationService->getForDoctor($doctor, $existingPrescription->consultation_id);

        return DB::transaction(function () use ($doctor, $prescriptionId, $clinicId, $items): Prescription {
            $prescription = Prescription::query()
                ->where('clinic_id', $clinicId)
                ->lockForUpdate()
                ->findOrFail($prescriptionId);

            $consultation = $this->consultationQuery($doctor, $clinicId)
                ->lockForUpdate()
                ->findOrFail($prescription->consultation_id);

            $this->ensureConsultationIsOpen($consultation, $clinicId);

            $existingItems = PrescriptionItem::query()
                ->where('prescription_id', $prescription->id)
                ->where('clinic_id', $clinicId)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($existingItems->count() !== $prescription->items()->count()) {
                throw new ConflictHttpException(
                    'Prescription items do not belong to the current clinic.'
                );
            }

            $retainedIds = [];

            foreach ($items as $index => $item) {
                if (isset($item['id'])) {
                    $existingItem = $existingItems->get($item['id']);

                    if (!$existingItem) {
                        throw ValidationException::withMessages([
                            "items.{$index}.id" => ['The selected medication item does not belong to this prescription.'],
                        ]);
                    }

                    $existingItem->fill($this->itemAttributes($item));
                    $existingItem->save();
                    $retainedIds[] = $existingItem->id;
                } else {
                    $newItem = $prescription->items()->create($this->itemAttributes($item));
                    $retainedIds[] = $newItem->id;
                }
            }

            $prescription->items()
                ->where('clinic_id', $clinicId)
                ->whereNotIn('id', $retainedIds)
                ->delete();

            return $prescription->load($this->resourceRelations($clinicId));
        });
    }

    private function consultationQuery(User $doctor, string $clinicId)
    {
        return Consultation::query()
            ->where('clinic_id', $clinicId)
            ->where('doctor_id', $doctor->id);
    }

    private function ensureConsultationIsOpen(Consultation $consultation, string $clinicId): void
    {
        $appointment = Appointment::query()
            ->where('clinic_id', $clinicId)
            ->lockForUpdate()
            ->findOrFail($consultation->appointment_id);

        if ((string) $appointment->patient_id !== (string) $consultation->patient_id) {
            abort(404);
        }

        if ($appointment->status === 'completed') {
            throw new ConflictHttpException(
                'Prescriptions for completed consultations are read-only.'
            );
        }
    }

    private function itemAttributes(array $item): array
    {
        return [
            'clinic_id' => $this->tenantContext->clinicId(),
            'medication_name' => $item['medication_name'],
            'dose' => $item['dose'],
            'frequency' => $item['frequency'],
            'duration' => $item['duration'],
            'quantity' => (string) $item['quantity'],
            'instructions' => $item['instructions'] ?? null,
        ];
    }

    private function resourceRelations(string $clinicId): array
    {
        return [
            'clinic' => fn ($query) => $query->whereKey($clinicId),
            'items.clinic' => fn ($query) => $query->whereKey($clinicId),
            'consultation' => fn ($query) => $query->where('clinic_id', $clinicId)->with([
                'appointment' => fn ($appointmentQuery) => $appointmentQuery->where('clinic_id', $clinicId),
                'patient' => fn ($patientQuery) => $patientQuery->where('clinic_id', $clinicId),
                'doctor' => fn ($doctorQuery) => $doctorQuery
                    ->where('clinic_id', $clinicId)
                    ->where('role', 'doctor'),
            ]),
        ];
    }

    private function isDuplicatePrescriptionViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'prescriptions_consultation_id_unique')
            || str_contains($message, 'unique constraint failed: prescriptions.consultation_id');
    }
}
