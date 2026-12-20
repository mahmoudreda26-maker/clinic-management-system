<?php

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->clinic = Clinic::create(['name' => 'Prescription Clinic']);
    $this->doctor = prescriptionFixtureUser($this->clinic, 'prescription-doctor', 'doctor', true);
    $this->receptionist = prescriptionFixtureUser($this->clinic, 'prescription-receptionist', 'receptionist', true);
    $this->patient = prescriptionFixturePatient($this->clinic, '32345678901234');
    $this->appointment = prescriptionFixtureAppointment($this->clinic, $this->patient, $this->receptionist);
    $this->consultation = prescriptionFixtureConsultation(
        $this->clinic,
        $this->doctor,
        $this->patient,
        $this->appointment
    );
    $this->prescriptionUrl = fn (): string => '/api/consultations/'.$this->consultation->id.'/prescription';
});

it('creates a prescription with multiple medication items and string quantities', function (): void {
    $response = $this->actingAs($this->doctor, 'sanctum')
        ->postJson(($this->prescriptionUrl)(), [
            'items' => [
                prescriptionFixtureItem(['quantity' => '10 tablets']),
                prescriptionFixtureItem([
                    'medication_name' => 'Liquid medicine',
                    'quantity' => '100 ml',
                    'instructions' => 'Shake before use',
                ]),
            ],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.consultation_id', $this->consultation->id)
        ->assertJsonPath('data.items.0.quantity', '10 tablets')
        ->assertJsonPath('data.items.1.quantity', '100 ml');

    $this->assertDatabaseHas('prescriptions', [
        'clinic_id' => $this->clinic->id,
        'consultation_id' => $this->consultation->id,
    ]);
    expect($this->consultation->prescription->items)->toHaveCount(2);
});

it('returns prescription clinic and safe consultation summaries when showing a prescription', function (): void {
    $prescription = $this->consultation->prescription()->create([
        'clinic_id' => $this->clinic->id,
    ]);
    $prescription->items()->create([
        'clinic_id' => $this->clinic->id,
        'medication_name' => 'Test medicine',
        'dose' => '1 tablet',
        'frequency' => 'Once daily',
        'duration' => '5 days',
        'quantity' => '5 tablets',
    ]);

    $this->actingAs($this->doctor, 'sanctum')
        ->getJson(($this->prescriptionUrl)())
        ->assertOk()
        ->assertJsonPath('data.clinic.name', 'Prescription Clinic')
        ->assertJsonPath('data.consultation.patient.name', 'Prescription Patient')
        ->assertJsonPath('data.consultation.doctor.name', 'Prescription-doctor')
        ->assertJsonPath('data.items.0.clinic.name', 'Prescription Clinic')
        ->assertJsonMissingPath('data.consultation.diagnosis');
});

it('rejects a second prescription and empty or incomplete item lists', function (): void {
    $this->actingAs($this->doctor, 'sanctum')
        ->postJson(($this->prescriptionUrl)(), [
            'items' => [prescriptionFixtureItem()],
        ])->assertCreated();

    $this->postJson(($this->prescriptionUrl)(), [
        'items' => [prescriptionFixtureItem()],
    ])->assertStatus(409);

    $emptyConsultation = prescriptionFixtureConsultation(
        $this->clinic,
        $this->doctor,
        $this->patient,
        prescriptionFixtureAppointment($this->clinic, $this->patient, $this->receptionist)
    );

    $this->postJson('/api/consultations/'.$emptyConsultation->id.'/prescription', [
        'items' => [],
    ])->assertUnprocessable();

    $this->postJson('/api/consultations/'.$emptyConsultation->id.'/prescription', [
        'items' => [[
            'medication_name' => 'Incomplete medicine',
            'dose' => '1 unit',
            'frequency' => 'Once daily',
            'duration' => '5 days',
        ]],
    ])->assertUnprocessable();
});

it('rejects invalid, cross-clinic, and another doctors consultations', function (): void {
    $this->actingAs($this->doctor, 'sanctum')
        ->postJson('/api/consultations/'.Illuminate\Support\Str::uuid().'/prescription', [
            'items' => [prescriptionFixtureItem()],
        ])->assertNotFound();

    $otherDoctor = prescriptionFixtureUser($this->clinic, 'other-prescription-doctor', 'doctor', true);
    $otherConsultation = prescriptionFixtureConsultation(
        $this->clinic,
        $otherDoctor,
        $this->patient,
        prescriptionFixtureAppointment($this->clinic, $this->patient, $this->receptionist)
    );

    $this->postJson('/api/consultations/'.$otherConsultation->id.'/prescription', [
        'items' => [prescriptionFixtureItem()],
    ])->assertNotFound();

    $otherClinic = Clinic::create(['name' => 'External Prescription Clinic']);
    $externalDoctor = prescriptionFixtureUser($otherClinic, 'external-prescription-doctor', 'doctor', true);
    $externalReceptionist = prescriptionFixtureUser($otherClinic, 'external-prescription-receptionist', 'receptionist', true);
    $externalPatient = prescriptionFixturePatient($otherClinic, '42345678901234');
    $externalConsultation = prescriptionFixtureConsultation(
        $otherClinic,
        $externalDoctor,
        $externalPatient,
        prescriptionFixtureAppointment($otherClinic, $externalPatient, $externalReceptionist)
    );

    $this->postJson('/api/consultations/'.$externalConsultation->id.'/prescription', [
        'items' => [prescriptionFixtureItem()],
    ])->assertNotFound();
});

it('rejects inactive doctors and client-supplied ownership fields', function (): void {
    $inactiveDoctor = prescriptionFixtureUser($this->clinic, 'inactive-prescription-doctor', 'doctor', false);

    $this->actingAs($inactiveDoctor, 'sanctum')
        ->postJson(($this->prescriptionUrl)(), [
            'items' => [prescriptionFixtureItem()],
        ])->assertForbidden();

    $this->actingAs($this->doctor, 'sanctum')
        ->postJson(($this->prescriptionUrl)(), [
            'clinic_id' => $this->clinic->id,
            'doctor_id' => $this->doctor->id,
            'items' => [prescriptionFixtureItem()],
        ])->assertUnprocessable();
});

it('updates existing items, adds new items, and removes omitted items', function (): void {
    $prescription = prescriptionFixturePrescription($this->clinic, $this->consultation);
    $firstItem = $prescription->items()->create([
        'clinic_id' => $this->clinic->id,
        ...prescriptionFixtureItem(),
    ]);
    $removedItem = $prescription->items()->create([
        'clinic_id' => $this->clinic->id,
        ...prescriptionFixtureItem([
        'medication_name' => 'Remove this',
        ]),
    ]);

    $this->actingAs($this->doctor, 'sanctum')
        ->patchJson('/api/prescriptions/'.$prescription->id, [
            'items' => [
                [
                    'id' => $firstItem->id,
                    ...prescriptionFixtureItem([
                        'dose' => '2 tablets',
                        'quantity' => '2 strips',
                    ]),
                ],
                prescriptionFixtureItem([
                    'medication_name' => 'Added medicine',
                    'quantity' => '1 bottle',
                ]),
            ],
        ])->assertOk()
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.items.0.dose', '2 tablets')
        ->assertJsonPath('data.items.0.quantity', '2 strips');

    expect($firstItem->fresh()->dose)->toBe('2 tablets')
        ->and($removedItem->fresh())->toBeNull()
        ->and($prescription->fresh()->items)->toHaveCount(2);
});

it('rejects prescription updates using an item from another prescription or a nonexistent item', function (): void {
    $prescription = prescriptionFixturePrescription($this->clinic, $this->consultation);
    $prescription->items()->create([
        'clinic_id' => $this->clinic->id,
        ...prescriptionFixtureItem(),
    ]);

    $otherConsultation = prescriptionFixtureConsultation(
        $this->clinic,
        $this->doctor,
        $this->patient,
        prescriptionFixtureAppointment($this->clinic, $this->patient, $this->receptionist)
    );
    $otherPrescription = prescriptionFixturePrescription($this->clinic, $otherConsultation);
    $foreignItem = $otherPrescription->items()->create([
        'clinic_id' => $this->clinic->id,
        ...prescriptionFixtureItem([
        'medication_name' => 'Belongs to another prescription',
        ]),
    ]);

    $this->actingAs($this->doctor, 'sanctum')
        ->patchJson('/api/prescriptions/'.$prescription->id, [
            'items' => [[
                'id' => $foreignItem->id,
                ...prescriptionFixtureItem(),
            ]],
        ])->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.id');

    $this->patchJson('/api/prescriptions/'.$prescription->id, [
        'items' => [[
            'id' => Illuminate\Support\Str::uuid()->toString(),
            ...prescriptionFixtureItem(),
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.id');
});

it('rejects updates if any persisted prescription item belongs to another clinic', function (): void {
    $prescription = prescriptionFixturePrescription($this->clinic, $this->consultation);
    $prescription->items()->create([
        'clinic_id' => $this->clinic->id,
        ...prescriptionFixtureItem(),
    ]);

    $otherClinic = Clinic::create(['name' => 'Foreign Item Clinic']);
    $foreignItem = $prescription->items()->create([
        'clinic_id' => $otherClinic->id,
        ...prescriptionFixtureItem(['medication_name' => 'Foreign clinic medicine']),
    ]);

    $this->actingAs($this->doctor, 'sanctum')
        ->patchJson('/api/prescriptions/'.$prescription->id, [
            'items' => [prescriptionFixtureItem()],
        ])->assertStatus(409);

    expect($foreignItem->fresh())->not->toBeNull();
});

it('returns prescription and items after consultation completion but prevents updates', function (): void {
    $prescription = prescriptionFixturePrescription($this->clinic, $this->consultation);
    $item = $prescription->items()->create([
        'clinic_id' => $this->clinic->id,
        ...prescriptionFixtureItem(),
    ]);

    $this->appointment->forceFill([
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $this->actingAs($this->doctor, 'sanctum')
        ->getJson(($this->prescriptionUrl)())
        ->assertOk()
        ->assertJsonPath('data.id', $prescription->id)
        ->assertJsonPath('data.items.0.id', $item->id);

    $this->patchJson('/api/prescriptions/'.$prescription->id, [
        'items' => [[
            'id' => $item->id,
            ...prescriptionFixtureItem(['dose' => 'Changed dose']),
        ]],
    ])->assertStatus(409);

    expect($item->fresh()->dose)->toBe('1 tablet');
});

it('rolls back prescription and prior item inserts when an item insert fails', function (): void {
    App\Models\PrescriptionItem::creating(function (PrescriptionItem $item): void {
        if ($item->medication_name === 'Trigger failure') {
            throw new RuntimeException('Simulated item insert failure.');
        }
    });

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->doctor, 'sanctum')
        ->postJson(($this->prescriptionUrl)(), [
            'items' => [
                prescriptionFixtureItem(),
                prescriptionFixtureItem(['medication_name' => 'Trigger failure']),
            ],
        ]))->toThrow(RuntimeException::class);

    $this->assertDatabaseMissing('prescriptions', [
        'consultation_id' => $this->consultation->id,
    ]);
    expect(PrescriptionItem::query()->count())->toBe(0);
});

it('rolls back item updates when an item update fails', function (): void {
    $prescription = prescriptionFixturePrescription($this->clinic, $this->consultation);
    $item = $prescription->items()->create([
        'clinic_id' => $this->clinic->id,
        ...prescriptionFixtureItem(),
    ]);

    PrescriptionItem::updated(function (PrescriptionItem $updatedItem): void {
        if ($updatedItem->dose === 'Trigger failure') {
            throw new RuntimeException('Simulated item update failure.');
        }
    });

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->doctor, 'sanctum')
        ->patchJson('/api/prescriptions/'.$prescription->id, [
            'items' => [[
                'id' => $item->id,
                ...prescriptionFixtureItem(['dose' => 'Trigger failure']),
            ]],
        ]))->toThrow(RuntimeException::class);

    expect($item->fresh()->dose)->toBe('1 tablet');
});

function prescriptionFixtureItem(array $overrides = []): array
{
    return array_merge([
        'medication_name' => 'Pain reliever',
        'dose' => '1 tablet',
        'frequency' => 'Twice daily',
        'duration' => '5 days',
        'quantity' => '10 tablets',
        'instructions' => null,
    ], $overrides);
}

function prescriptionFixtureUser(Clinic $clinic, string $username, string $role, bool $active): User
{
    return User::create([
        'clinic_id' => $clinic->id,
        'name' => ucfirst($username),
        'username' => $username,
        'email' => $username.'@example.test',
        'phone' => '01'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT),
        'password' => 'password',
        'role' => $role,
        'is_active' => $active,
    ]);
}

function prescriptionFixturePatient(Clinic $clinic, string $nationalId): Patient
{
    return Patient::create([
        'clinic_id' => $clinic->id,
        'name' => 'Prescription Patient',
        'national_id' => $nationalId,
        'phone' => '01000000098',
    ]);
}

function prescriptionFixtureAppointment(Clinic $clinic, Patient $patient, User $creator): Appointment
{
    return Appointment::create([
        'clinic_id' => $clinic->id,
        'patient_id' => $patient->id,
        'user_id' => $creator->id,
        'appointment_date' => now()->toDateString(),
        'appointment_time' => '09:00:00',
        'consultation_fee' => 100,
        'status' => 'in_consultation',
    ]);
}

function prescriptionFixtureConsultation(
    Clinic $clinic,
    User $doctor,
    Patient $patient,
    Appointment $appointment
): Consultation {
    return $appointment->consultation()->create([
        'clinic_id' => $clinic->id,
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'diagnosis' => 'Prescription test diagnosis',
    ]);
}

function prescriptionFixturePrescription(Clinic $clinic, Consultation $consultation): Prescription
{
    return $consultation->prescription()->create(['clinic_id' => $clinic->id]);
}
