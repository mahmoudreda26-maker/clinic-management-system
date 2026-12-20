<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Patient;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AppointmentService
{
    public function getAllAppointments()
    {
        return Appointment::where('clinic_id', auth()->user()->clinic_id)
            ->with($this->resourceRelations((string) auth()->user()->clinic_id))
            ->paginate(15);
    }

    public function getAppointmentId(string $appointmentId)
    {
        return Appointment::where('clinic_id', auth()->user()->clinic_id)
            ->with($this->resourceRelations((string) auth()->user()->clinic_id))
            ->findOrFail($appointmentId);
    }

    public function createAppointment(array $data)
    {
        $this->validatePatientOwnership($data);

        unset($data['clinic_id']);

        $data['clinic_id'] = auth()->user()->clinic_id;
        $data['user_id'] = auth()->id();

        return Appointment::create($data)->load(
            $this->resourceRelations((string) $data['clinic_id'])
        );
    }

    public function updateAppointment(string $appointmentId, array $data)
    {
        $appointment = $this->getAppointmentId($appointmentId);

        if ($appointment->status === 'completed') {
            throw new ConflictHttpException(
                'Completed appointments cannot be changed.'
            );
        }

        if (($data['status'] ?? null) === 'completed') {
            throw new ConflictHttpException(
                'Appointments can only be completed through consultation completion.'
            );
        }

        $this->validatePatientOwnership($data);

        unset($data['clinic_id']);
        unset($data['user_id']);

        $appointment->update($data);

        return $appointment->load($this->resourceRelations((string) $appointment->clinic_id));
    }

    public function deleteAppointment(string $appointmentId)
    {
        $appointment = $this->getAppointmentId($appointmentId);

        return $appointment->delete();
    }

    private function validatePatientOwnership(array $data): void
    {
        if (!array_key_exists('patient_id', $data)) {
            return;
        }

        $clinicId = auth()->user()->clinic_id;
        $belongsToClinic = is_string($data['patient_id'])
            && Patient::query()
                ->where('clinic_id', $clinicId)
                ->whereKey($data['patient_id'])
                ->exists();

        if (!$belongsToClinic) {
            throw ValidationException::withMessages([
                'patient_id' => ['The selected patient is invalid for this clinic.'],
            ]);
        }
    }

    private function resourceRelations(string $clinicId): array
    {
        return [
            'clinic' => fn ($query) => $query->whereKey($clinicId),
            'patient' => fn ($query) => $query->where('clinic_id', $clinicId),
            'user' => fn ($query) => $query->where('clinic_id', $clinicId),
            'consultation.doctor' => fn ($query) => $query
                ->where('clinic_id', $clinicId)
                ->where('role', 'doctor'),
        ];
    }
}
