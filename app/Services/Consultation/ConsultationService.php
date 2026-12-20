<?php

namespace App\Services\Consultation;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ConsultationService
{
    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    public function create(User $doctor, array $data): Consultation
    {
        $clinicId = $this->clinicIdFor($doctor);

        try {
            return DB::transaction(function () use ($doctor, $clinicId, $data): Consultation {
                $appointment = Appointment::query()
                    ->where('clinic_id', $clinicId)
                    ->lockForUpdate()
                    ->findOrFail($data['appointment_id']);

                if (in_array($appointment->status, ['completed', 'cancelled'], true)) {
                    throw new ConflictHttpException(
                        'A consultation cannot be created for a completed or cancelled appointment.'
                    );
                }

                if ($appointment->consultation()->exists()) {
                    throw new ConflictHttpException(
                        'This appointment already has a consultation.'
                    );
                }

                $patient = Patient::query()
                    ->where('clinic_id', $clinicId)
                    ->findOrFail($appointment->patient_id);

                return $appointment->consultation()->create([
                    'clinic_id' => $clinicId,
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'diagnosis' => $data['diagnosis'],
                    'notes' => $data['notes'] ?? null,
                ])->load($this->resourceRelations($clinicId));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictHttpException(
                'This appointment already has a consultation.',
                $exception
            );
        } catch (QueryException $exception) {
            // Some database drivers report unique violations as QueryException only.
            if ($this->isDuplicateAppointmentViolation($exception)) {
                throw new ConflictHttpException(
                    'This appointment already has a consultation.',
                    $exception
                );
            }

            throw $exception;
        }
    }

    public function getForDoctor(User $doctor, string $consultationId): Consultation
    {
        $clinicId = $this->clinicIdFor($doctor);

        $consultation = $this->consultationQuery($doctor, $clinicId)
            ->findOrFail($consultationId);

        return $this->loadAndVerifyRelatedRecords($consultation, $clinicId);
    }

    public function update(User $doctor, string $consultationId, array $data): Consultation
    {
        $clinicId = $this->clinicIdFor($doctor);

        return DB::transaction(function () use ($doctor, $consultationId, $clinicId, $data): Consultation {
            $consultation = $this->consultationQuery($doctor, $clinicId)
                ->lockForUpdate()
                ->findOrFail($consultationId);

            $appointment = Appointment::query()
                ->where('clinic_id', $clinicId)
                ->lockForUpdate()
                ->findOrFail($consultation->appointment_id);

            $this->ensureNotCompleted($appointment);

            $consultation->fill(array_intersect_key($data, array_flip(['diagnosis', 'notes'])));
            $consultation->save();

            return $this->loadAndVerifyRelatedRecords($consultation->refresh(), $clinicId);
        });
    }

    public function complete(User $doctor, string $consultationId): Consultation
    {
        $clinicId = $this->clinicIdFor($doctor);

        return DB::transaction(function () use ($doctor, $consultationId, $clinicId): Consultation {
            $consultation = $this->consultationQuery($doctor, $clinicId)
                ->lockForUpdate()
                ->findOrFail($consultationId);

            $appointment = Appointment::query()
                ->where('clinic_id', $clinicId)
                ->lockForUpdate()
                ->findOrFail($consultation->appointment_id);

            $this->ensureNotCompleted($appointment);

            if ($appointment->status === 'cancelled') {
                throw new ConflictHttpException(
                    'A cancelled appointment cannot be completed as a consultation.'
                );
            }

            if (!is_string($consultation->diagnosis) || trim($consultation->diagnosis) === '') {
                throw ValidationException::withMessages([
                    'diagnosis' => ['A diagnosis is required before completing the consultation.'],
                ]);
            }

            $appointment->status = 'completed';
            $appointment->completed_at = now();
            $appointment->save();

            return $this->loadAndVerifyRelatedRecords($consultation, $clinicId);
        });
    }

    private function clinicIdFor(User $doctor): string
    {
        $clinicId = $this->tenantContext->clinicId();

        if (
            $doctor->role !== 'doctor'
            || !$doctor->is_active
            || !$doctor->clinic_id
            || (string) $doctor->clinic_id !== $clinicId
        ) {
            throw new AuthorizationException('An active doctor in the current clinic is required.');
        }

        return $clinicId;
    }

    private function consultationQuery(User $doctor, string $clinicId)
    {
        return Consultation::query()
            ->where('clinic_id', $clinicId)
            ->where('doctor_id', $doctor->id);
    }

    private function ensureNotCompleted(Appointment $appointment): void
    {
        if ($appointment->status === 'completed') {
            throw new ConflictHttpException('Completed consultations are read-only.');
        }
    }

    private function loadAndVerifyRelatedRecords(Consultation $consultation, string $clinicId): Consultation
    {
        $appointment = Appointment::query()
            ->where('clinic_id', $clinicId)
            ->findOrFail($consultation->appointment_id);

        if ((string) $appointment->patient_id !== (string) $consultation->patient_id) {
            abort(404);
        }

        Patient::query()
            ->where('clinic_id', $clinicId)
            ->findOrFail($consultation->patient_id);

        User::query()
            ->where('clinic_id', $clinicId)
            ->where('role', 'doctor')
            ->findOrFail($consultation->doctor_id);

        return $consultation->load([
            'clinic' => fn ($query) => $query->whereKey($clinicId),
            'appointment' => fn ($query) => $query->where('clinic_id', $clinicId),
            'patient' => fn ($query) => $query->where('clinic_id', $clinicId),
            'doctor' => fn ($query) => $query
                ->where('clinic_id', $clinicId)
                ->where('role', 'doctor'),
        ]);
    }

    private function resourceRelations(string $clinicId): array
    {
        return [
            'clinic' => fn ($query) => $query->whereKey($clinicId),
            'appointment' => fn ($query) => $query->where('clinic_id', $clinicId),
            'patient' => fn ($query) => $query->where('clinic_id', $clinicId),
            'doctor' => fn ($query) => $query
                ->where('clinic_id', $clinicId)
                ->where('role', 'doctor'),
        ];
    }

    private function isDuplicateAppointmentViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'consultations_appointment_id_unique')
            || str_contains($message, 'unique constraint failed: consultations.appointment_id')
            || str_contains($message, 'duplicate entry');
    }
}
