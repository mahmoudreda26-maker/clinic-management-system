<?php

namespace Database\Seeders;

use App\Models\Patient;
use Database\Seeders\Concerns\ClinicTestSeeder;
use RuntimeException;

class PatientSeeder extends ClinicTestSeeder
{
    public function run(): void
    {
        $this->clinic(ClinicSeeder::SMILE_ID, 'Smile Dental Center');
        $this->clinic(ClinicSeeder::SHIFA_ID, 'Al Shifa Medical Center');
        $this->clinic(ClinicSeeder::CARE_ID, 'Care Plus Clinic');

        $this->ensurePatient(ClinicSeeder::SMILE_ID, '10000000000001', 'Farida Ibrahim', '01091001001');
        $this->ensurePatient(ClinicSeeder::SMILE_ID, '10000000000002', 'Ziad Mahmoud', '01091001002');
        $this->ensurePatient(ClinicSeeder::SMILE_ID, '10000000000003', 'Nour El Din', '01091001003');
        $this->ensurePatient(ClinicSeeder::SMILE_ID, '10000000000004', 'Heba Reda', '01091001004');
        $this->ensurePatient(ClinicSeeder::SMILE_ID, '10000000000005', 'Adel Tamer', '01091001005');

        $this->ensurePatient(ClinicSeeder::SHIFA_ID, '10000000000006', 'Mona Rashed', '01091002001');
        $this->ensurePatient(ClinicSeeder::SHIFA_ID, '10000000000007', 'Bassem Nader', '01091002002');
        $this->ensurePatient(ClinicSeeder::SHIFA_ID, '10000000000008', 'Dina Wael', '01091002003');
        $this->ensurePatient(ClinicSeeder::SHIFA_ID, '10000000000009', 'Fady Hatem', '01091002004');
        $this->ensurePatient(ClinicSeeder::SHIFA_ID, '10000000000010', 'Reem Ashraf', '01091002005');

        $this->ensurePatient(ClinicSeeder::CARE_ID, '10000000000011', 'Maged Sherif', '01091003001');
        $this->ensurePatient(ClinicSeeder::CARE_ID, '10000000000012', 'Yara Ayman', '01091003002');
        $this->ensurePatient(ClinicSeeder::CARE_ID, '10000000000013', 'Mostafa Ehab', '01091003003');
        $this->ensurePatient(ClinicSeeder::CARE_ID, '10000000000014', 'Salma Wael', '01091003004');
        $this->ensurePatient(ClinicSeeder::CARE_ID, '10000000000015', 'Ramy Fawzy', '01091003005');
    }

    private function ensurePatient(string $clinicId, string $nationalId, string $name, string $phone): void
    {
        $conflicts = Patient::query()->where('national_id', $nationalId)->orWhere('phone', $phone)->get();
        if ($conflicts->count() > 1) {
            throw new RuntimeException("Patient identifiers {$nationalId} and {$phone} resolve to multiple records; refusing to modify them.");
        }

        if ($existing = $conflicts->first()) {
            if ((string) $existing->clinic_id !== $clinicId || $existing->national_id !== $nationalId || $existing->name !== $name || $existing->phone !== $phone) {
                throw new RuntimeException("Existing patient {$existing->id} conflicts with seeded patient {$nationalId}; refusing to reassign or modify it.");
            }

            return;
        }

        Patient::query()->create([
            'clinic_id' => $clinicId,
            'national_id' => $nationalId,
            'name' => $name,
            'phone' => $phone,
        ]);
    }
}
