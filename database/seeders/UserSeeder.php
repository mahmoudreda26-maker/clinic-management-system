<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->clinic(ClinicSeeder::SMILE_ID, 'Smile Dental Center');
        $this->clinic(ClinicSeeder::SHIFA_ID, 'Al Shifa Medical Center');
        $this->clinic(ClinicSeeder::CARE_ID, 'Care Plus Clinic');

        $this->ensureUser(ClinicSeeder::SMILE_ID, 'Nadia Hassan', 'smile.owner', 'nadia.owner@smile-demo.test', '01090001001', 'owner', null, 'SM-TEST-000001');
        $this->ensureUser(ClinicSeeder::SMILE_ID, 'Omar Farouk', 'smile.dr.omar', 'omar.doctor@smile-demo.test', '01090001002', 'doctor', 'General Dentistry', 'SM-TEST-000002');
        $this->ensureUser(ClinicSeeder::SMILE_ID, 'Mariam Adel', 'smile.dr.mariam', 'mariam.doctor@smile-demo.test', '01090001003', 'doctor', 'Orthodontics', 'SM-TEST-000003');
        $this->ensureUser(ClinicSeeder::SMILE_ID, 'Karim Nabil', 'smile.reception', 'karim.reception@smile-demo.test', '01090001004', 'receptionist', null, 'SM-TEST-000004');

        $this->ensureUser(ClinicSeeder::SHIFA_ID, 'Salma Youssef', 'shifa.owner', 'salma.owner@shifa-demo.test', '01090002001', 'owner', null, 'SH-TEST-000001');
        $this->ensureUser(ClinicSeeder::SHIFA_ID, 'Tarek Mostafa', 'shifa.dr.tarek', 'tarek.doctor@shifa-demo.test', '01090002002', 'doctor', 'Family Medicine', 'SH-TEST-000002');
        $this->ensureUser(ClinicSeeder::SHIFA_ID, 'Hana Samir', 'shifa.dr.hana', 'hana.doctor@shifa-demo.test', '01090002003', 'doctor', 'Internal Medicine', 'SH-TEST-000003');
        $this->ensureUser(ClinicSeeder::SHIFA_ID, 'Youssef Emad', 'shifa.reception', 'youssef.reception@shifa-demo.test', '01090002004', 'receptionist', null, 'SH-TEST-000004');

        $this->ensureUser(ClinicSeeder::CARE_ID, 'Rana Khaled', 'care.owner', 'rana.owner@careplus-demo.test', '01090003001', 'owner', null, 'CP-TEST-000001');
        $this->ensureUser(ClinicSeeder::CARE_ID, 'Hossam Galal', 'care.dr.hossam', 'hossam.doctor@careplus-demo.test', '01090003002', 'doctor', 'Dermatology', 'CP-TEST-000002');
        $this->ensureUser(ClinicSeeder::CARE_ID, 'Laila Fathy', 'care.dr.laila', 'laila.doctor@careplus-demo.test', '01090003003', 'doctor', 'Pediatrics', 'CP-TEST-000003');
        $this->ensureUser(ClinicSeeder::CARE_ID, 'Amr Saeed', 'care.reception', 'amr.reception@careplus-demo.test', '01090003004', 'receptionist', null, 'CP-TEST-000004');
    }

    private function clinic(string $id, string $name): void
    {
        $clinic = Clinic::query()->find($id);
        if (!$clinic || $clinic->name !== $name) {
            throw new RuntimeException("Required clinic '{$name}' ({$id}) is missing or conflicting.");
        }
    }

    private function ensureUser(string $clinicId, string $name, string $username, string $email, string $phone, string $role, ?string $specialty, string $nationalId): void
    {
        $conflicts = User::query()
            ->where('email', $email)
            ->orWhere('username', $username)
            ->orWhere('phone', $phone)
            ->orWhere('national_id', $nationalId)
            ->get();

        if ($conflicts->count() > 1) {
            throw new RuntimeException("User identifiers for {$email} resolve to multiple existing accounts; refusing to change them.");
        }

        if ($existing = $conflicts->first()) {
            $expected = [
                'clinic_id' => $clinicId,
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'phone' => $phone,
                'role' => $role,
                'specialty' => $specialty,
                'national_id' => $nationalId,
                'is_active' => true,
            ];
            foreach ($expected as $field => $value) {
                if ((string) $existing->{$field} !== (string) $value) {
                    throw new RuntimeException("Existing user {$existing->id} conflicts with seeded {$field} for {$email}; refusing to reassign or modify it.");
                }
            }
            if (!Hash::check('ClinicTest!2026', $existing->password)) {
                throw new RuntimeException("Existing user {$email} has a different password; refusing to overwrite it.");
            }

            return;
        }

        (new User())->forceFill([
            'clinic_id' => $clinicId,
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'phone' => $phone,
            'role' => $role,
            'specialty' => $specialty,
            'national_id' => $nationalId,
            'password' => Hash::make('ClinicTest!2026'),
            'is_active' => true,
        ])->save();
    }
}
