<?php

namespace Database\Seeders\Concerns;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

abstract class ClinicTestSeeder extends Seeder
{
    protected const PASSWORD = 'ClinicTest!2026';

    protected function clinic(string $id, string $name): Clinic
    {
        $clinic = Clinic::query()->find($id);
        if (!$clinic || $clinic->name !== $name) {
            throw new RuntimeException("Required clinic '{$name}' ({$id}) is missing or conflicts with existing data. Run the seeders in DatabaseSeeder order.");
        }

        return $clinic;
    }

    protected function user(string $email, string $clinicId, string $role): User
    {
        $user = User::query()->where('email', $email)->first();
        if (!$user || (string) $user->clinic_id !== $clinicId || $user->role !== $role || !$user->is_active) {
            throw new RuntimeException("Required {$role} '{$email}' is missing or belongs to a different clinic.");
        }

        return $user;
    }

    protected function patient(string $nationalId, string $clinicId): Patient
    {
        $patient = Patient::query()->where('national_id', $nationalId)->first();
        if (!$patient || (string) $patient->clinic_id !== $clinicId) {
            throw new RuntimeException("Required patient national ID {$nationalId} is missing or belongs to a different clinic.");
        }

        return $patient;
    }

    protected function appointment(User $receptionist, Patient $patient, string $date, string $time, string $fee, string $status): Appointment
    {
        Auth::setUser($receptionist);

        $matches = Appointment::query()
            ->where('clinic_id', $receptionist->clinic_id)
            ->where('patient_id', $patient->id)
            ->whereDate('appointment_date', $date)
            ->whereTime('appointment_time', $time)
            ->get();

        if ($matches->count() > 1) {
            throw new RuntimeException("Multiple appointments already occupy seeded slot {$date} {$time} for patient {$patient->id}.");
        }

        if ($existing = $matches->first()) {
            $expected = [
                'clinic_id' => (string) $receptionist->clinic_id,
                'patient_id' => (string) $patient->id,
                'user_id' => (string) $receptionist->id,
                'consultation_fee' => $fee,
            ];
            foreach ($expected as $field => $value) {
                if ((string) $existing->{$field} !== $value) {
                    throw new RuntimeException("Existing appointment {$existing->id} conflicts with the seeded {$field}; refusing to modify it.");
                }
            }
            if ($existing->status !== $status && !($status === 'pending' && $existing->status === 'completed')) {
                throw new RuntimeException("Existing appointment {$existing->id} has status '{$existing->status}', expected '{$status}'.");
            }

            return $existing;
        }

        return app(\App\Services\AppointmentService::class)->createAppointment([
            'patient_id' => $patient->id,
            'appointment_date' => $date,
            'appointment_time' => $time,
            'consultation_fee' => $fee,
            'status' => $status,
        ]);
    }
}
