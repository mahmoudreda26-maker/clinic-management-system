<?php

namespace Database\Seeders;

use App\Models\Clinic;
use Illuminate\Database\Seeder;
use RuntimeException;

class ClinicSeeder extends Seeder
{
    public const SMILE_ID = '10000000-0000-4000-8000-000000000001';
    public const SHIFA_ID = '10000000-0000-4000-8000-000000000002';
    public const CARE_ID = '10000000-0000-4000-8000-000000000003';

    public function run(): void
    {
        $this->ensureClinic(self::SMILE_ID, 'Smile Dental Center');
        $this->ensureClinic(self::SHIFA_ID, 'Al Shifa Medical Center');
        $this->ensureClinic(self::CARE_ID, 'Care Plus Clinic');
    }

    private function ensureClinic(string $id, string $name): void
    {
        $clinic = Clinic::query()->find($id);

        if ($clinic) {
            if ($clinic->name !== $name) {
                throw new RuntimeException("Clinic ID {$id} is already used by '{$clinic->name}', expected '{$name}'.");
            }

            return;
        }

        $namedClinic = Clinic::query()->where('name', $name)->first();
        if ($namedClinic) {
            throw new RuntimeException("Clinic '{$name}' already exists with a different ID ({$namedClinic->id}); refusing to duplicate or reassign it.");
        }

        (new Clinic())->forceFill(['id' => $id, 'name' => $name])->save();
    }
}
