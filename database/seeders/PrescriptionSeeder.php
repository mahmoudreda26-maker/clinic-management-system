<?php

namespace Database\Seeders;

use App\Models\Consultation;
use App\Models\Prescription;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\Concerns\ClinicTestSeeder;
use RuntimeException;

class PrescriptionSeeder extends ClinicTestSeeder
{
    public function run(): void
    {
        $this->seedClinic(ClinicSeeder::SMILE_ID, [
            ['10000000000001', '2027-01-05', '09:00', 'omar.doctor@smile-demo.test', 'Ibuprofen', '200 mg', 'Every 8 hours as needed', '3 days', '9 tablets', 'Take with food; stop if stomach irritation occurs.'],
            ['10000000000002', '2027-01-05', '10:00', 'mariam.doctor@smile-demo.test', 'Chlorhexidine mouth rinse', '0.12% solution', 'Twice daily', '7 days', '1 bottle', 'Rinse for 30 seconds and spit out; do not swallow.'],
            ['10000000000003', '2027-01-05', '11:00', 'omar.doctor@smile-demo.test', 'Sodium fluoride toothpaste', '1.1% paste', 'Once nightly', '30 days', '1 tube', 'Use a pea-sized amount and avoid eating for 30 minutes.'],
        ], [
            ['Acetaminophen', '500 mg', 'Every 6 hours as needed', '2 days', '8 tablets', 'Do not exceed the label maximum daily dose.'],
            ['Warm saline rinse', '1 glass', 'After meals', '5 days', '15 rinses', 'Dissolve salt fully in warm water; spit out after rinsing.'],
            ['Chlorhexidine mouth rinse', '0.12% solution', 'Twice daily', '5 days', '1 bottle', 'Rinse and spit; keep separate from brushing by 30 minutes.'],
        ]);

        $this->seedClinic(ClinicSeeder::SHIFA_ID, [
            ['10000000000006', '2027-01-06', '09:00', 'tarek.doctor@shifa-demo.test', 'Paracetamol', '500 mg', 'Every 6 hours as needed', '3 days', '12 tablets', 'Use for fever or discomfort; follow package maximum daily dose.'],
            ['10000000000007', '2027-01-06', '10:00', 'hana.doctor@shifa-demo.test', 'Amlodipine', '5 mg', 'Once daily', '30 days', '30 tablets', 'Take at the same time each day; record home blood pressure readings.'],
            ['10000000000008', '2027-01-06', '11:00', 'tarek.doctor@shifa-demo.test', 'Cetirizine', '10 mg', 'Once daily as needed', '7 days', '7 tablets', 'May cause drowsiness; avoid driving if affected.'],
        ], [
            ['Saline nasal spray', '0.9% solution', 'Two sprays per nostril up to 4 times daily', '5 days', '1 bottle', 'Use clean nozzle and do not share the bottle.'],
            ['Losartan', '25 mg', 'Once daily', '30 days', '30 tablets', 'Take at the same time daily; report dizziness or faintness.'],
            ['Loratadine', '10 mg', 'Once daily', '7 days', '7 tablets', 'Stop and seek advice if an unexpected reaction occurs.'],
        ]);

        $this->seedClinic(ClinicSeeder::CARE_ID, [
            ['10000000000011', '2027-01-07', '09:00', 'hossam.doctor@careplus-demo.test', 'Hydrocortisone cream', '1% cream', 'Apply twice daily', '5 days', '1 small tube', 'Apply a thin layer to the affected area; avoid eyes and broken skin.'],
            ['10000000000012', '2027-01-07', '10:00', 'laila.doctor@careplus-demo.test', 'Paracetamol', '500 mg', 'Every 6 hours as needed', '3 days', '12 tablets', 'Use for discomfort and follow package maximum daily dose.'],
            ['10000000000013', '2027-01-07', '11:00', 'hossam.doctor@careplus-demo.test', 'Moisturizing cream', 'Fragrance-free', 'Apply twice daily', '14 days', '1 container', 'Apply after bathing and whenever the skin feels dry.'],
        ], [
            ['Cetirizine', '10 mg', 'Once daily as needed', '5 days', '5 tablets', 'May cause drowsiness; avoid driving if affected.'],
            ['Saline nasal spray', '0.9% solution', 'Two sprays per nostril up to 4 times daily', '5 days', '1 bottle', 'Use clean nozzle and do not share the bottle.'],
            ['Petrolatum ointment', 'Thin layer', 'Apply as needed', '10 days', '1 jar', 'For external use only.'],
        ]);
    }

    private function seedClinic(string $clinicId, array $consultationKeys, array $extraItems): void
    {
        app(TenantContext::class)->setClinicId($clinicId);
        $this->ensurePrescription($clinicId, $consultationKeys[0], $extraItems[0]);
        $this->ensurePrescription($clinicId, $consultationKeys[1], $extraItems[1]);
        $this->ensurePrescription($clinicId, $consultationKeys[2], $extraItems[2]);
        $this->completeConsultation($clinicId, $consultationKeys[0]);
        $this->completeConsultation($clinicId, $consultationKeys[1]);
    }

    private function consultation(string $clinicId, array $key): Consultation
    {
        $patient = $this->patient($key[0], $clinicId);
        $appointment = \App\Models\Appointment::query()->where('clinic_id', $clinicId)->where('patient_id', $patient->id)->whereDate('appointment_date', $key[1])->whereTime('appointment_time', $key[2])->first();
        if (!$appointment) {
            throw new RuntimeException("Seed appointment for {$key[0]} at {$key[1]} {$key[2]} is missing.");
        }
        $doctor = $this->user($key[3], $clinicId, 'doctor');
        $consultation = Consultation::query()->where('appointment_id', $appointment->id)->first();
        if (!$consultation || (string) $consultation->clinic_id !== $clinicId || (string) $consultation->doctor_id !== (string) $doctor->id) {
            throw new RuntimeException("Seed consultation for appointment {$appointment->id} is missing or belongs to another clinic/doctor.");
        }

        return $consultation;
    }

    private function ensurePrescription(string $clinicId, array $key, array $secondItem): void
    {
        $consultation = $this->consultation($clinicId, $key);
        $items = [
            [
                'medication_name' => $key[4], 'dose' => $key[5], 'frequency' => $key[6], 'duration' => $key[7], 'quantity' => $key[8], 'instructions' => $key[9],
            ],
            [
                'medication_name' => $secondItem[0], 'dose' => $secondItem[1], 'frequency' => $secondItem[2], 'duration' => $secondItem[3], 'quantity' => $secondItem[4], 'instructions' => $secondItem[5],
            ],
        ];
        $existing = Prescription::query()->where('consultation_id', $consultation->id)->with('items')->first();

        if ($existing) {
            if ((string) $existing->clinic_id !== $clinicId || $existing->items->count() !== 2) {
                throw new RuntimeException("Existing prescription {$existing->id} conflicts with the seeded clinic or item count.");
            }
            $this->verifyItem($existing->items[0], $clinicId, $items[0], $existing->id);
            $this->verifyItem($existing->items[1], $clinicId, $items[1], $existing->id);
            return;
        }

        $doctor = $this->user($key[3], $clinicId, 'doctor');
        app(\App\Services\Prescription\PrescriptionService::class)->create($doctor, $consultation->id, $items);
    }

    private function verifyItem($item, string $clinicId, array $expected, string $prescriptionId): void
    {
        foreach (['medication_name', 'dose', 'frequency', 'duration', 'quantity', 'instructions'] as $field) {
            if ((string) $item->{$field} !== (string) $expected[$field]) {
                throw new RuntimeException("Prescription {$prescriptionId} has a conflicting {$field}; refusing to change it.");
            }
        }
        if ((string) $item->clinic_id !== $clinicId) {
            throw new RuntimeException("Prescription item {$item->id} belongs to a different clinic.");
        }
    }

    private function completeConsultation(string $clinicId, array $key): void
    {
        $consultation = $this->consultation($clinicId, $key);
        $appointment = $consultation->appointment()->firstOrFail();
        if ($appointment->status === 'completed') {
            if (!$appointment->completed_at) {
                throw new RuntimeException("Completed appointment {$appointment->id} is missing completed_at.");
            }
            return;
        }
        if ($appointment->status === 'cancelled') {
            throw new RuntimeException("Cannot complete seeded consultation {$consultation->id}: its appointment is cancelled.");
        }

        $doctor = $this->user($key[3], $clinicId, 'doctor');
        app(\App\Services\Consultation\ConsultationService::class)->complete($doctor, $consultation->id);
    }
}
