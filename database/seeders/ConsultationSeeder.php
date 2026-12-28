<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\Concerns\ClinicTestSeeder;
use RuntimeException;

class ConsultationSeeder extends ClinicTestSeeder
{
    public function run(): void
    {
        $this->seedClinic(
            ClinicSeeder::SMILE_ID,
            ['10000000000001', '10000000000002', '10000000000003'],
            ['2027-01-05', '2027-01-05', '2027-01-05'],
            ['09:00', '10:00', '11:00'],
            ['omar.doctor@smile-demo.test', 'mariam.doctor@smile-demo.test', 'omar.doctor@smile-demo.test'],
            ['Caries affecting the lower left molar', 'Mild crowding of the upper anterior teeth', 'Localized gingival inflammation near the upper premolars'],
            ['Small occlusal lesion; no signs of acute infection.', 'Oral hygiene reviewed; orthodontic assessment recommended.', 'Bleeding on brushing reported; plaque control discussed.']
        );
        $this->seedClinic(
            ClinicSeeder::SHIFA_ID,
            ['10000000000006', '10000000000007', '10000000000008'],
            ['2027-01-06', '2027-01-06', '2027-01-06'],
            ['09:00', '10:00', '11:00'],
            ['tarek.doctor@shifa-demo.test', 'hana.doctor@shifa-demo.test', 'tarek.doctor@shifa-demo.test'],
            ['Acute uncomplicated upper respiratory infection', 'Essential hypertension, elevated reading', 'Seasonal allergic rhinitis'],
            ['Four days of congestion and sore throat; lungs clear on examination.', 'Repeat measurements remain above target; home readings requested.', 'Intermittent sneezing and itchy eyes; no breathing difficulty.']
        );
        $this->seedClinic(
            ClinicSeeder::CARE_ID,
            ['10000000000011', '10000000000012', '10000000000013'],
            ['2027-01-07', '2027-01-07', '2027-01-07'],
            ['09:00', '10:00', '11:00'],
            ['hossam.doctor@careplus-demo.test', 'laila.doctor@careplus-demo.test', 'hossam.doctor@careplus-demo.test'],
            ['Mild irritant contact dermatitis', 'Acute viral upper respiratory symptoms', 'Localized dry skin with mild itch'],
            ['Limited erythema on the hands; no blistering or secondary infection.', 'Normal work of breathing; supportive care and return precautions reviewed.', 'No rash or infection seen; skin care routine discussed.']
        );
    }

    private function seedClinic(string $clinicId, array $patientIds, array $dates, array $times, array $doctorEmails, array $diagnoses, array $notes): void
    {
        app(TenantContext::class)->setClinicId($clinicId);
        $this->ensureConsultation($clinicId, $patientIds[0], $dates[0], $times[0], $doctorEmails[0], $diagnoses[0], $notes[0]);
        $this->ensureConsultation($clinicId, $patientIds[1], $dates[1], $times[1], $doctorEmails[1], $diagnoses[1], $notes[1]);
        $this->ensureConsultation($clinicId, $patientIds[2], $dates[2], $times[2], $doctorEmails[2], $diagnoses[2], $notes[2]);
    }

    private function ensureConsultation(string $clinicId, string $patientNationalId, string $date, string $time, string $doctorEmail, string $diagnosis, string $notes): void
    {
        $patient = $this->patient($patientNationalId, $clinicId);
        $matches = Appointment::query()->where('clinic_id', $clinicId)->where('patient_id', $patient->id)->whereDate('appointment_date', $date)->whereTime('appointment_time', $time)->get();
        if ($matches->count() !== 1) {
            throw new RuntimeException("Expected exactly one seeded appointment for patient {$patientNationalId} on {$date} at {$time}; found {$matches->count()}.");
        }
        $appointment = $matches->first();
        $doctor = $this->user($doctorEmail, $clinicId, 'doctor');
        $existing = Consultation::query()->where('appointment_id', $appointment->id)->first();

        if ($existing) {
            if ((string) $existing->clinic_id !== $clinicId || (string) $existing->patient_id !== (string) $patient->id || (string) $existing->doctor_id !== (string) $doctor->id || $existing->diagnosis !== $diagnosis || $existing->notes !== $notes) {
                throw new RuntimeException("Existing consultation {$existing->id} conflicts with seeded data; refusing to modify or reassign it.");
            }
            return;
        }

        app(\App\Services\Consultation\ConsultationService::class)->create($doctor, [
            'appointment_id' => $appointment->id,
            'diagnosis' => $diagnosis,
            'notes' => $notes,
        ]);
    }
}
