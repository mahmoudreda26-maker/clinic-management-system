<?php

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\Consultation\ConsultationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->clinic = Clinic::create(['name' => 'Consultation Clinic']);
    $this->doctor = createConsultationFixtureUser($this->clinic, 'doctor', true, 'doctor');
    $this->receptionist = createConsultationFixtureUser($this->clinic, 'receptionist', true, 'receptionist');
    $this->patient = createConsultationFixturePatient($this->clinic, '12345678901234');
    $this->appointment = createConsultationFixtureAppointment(
        $this->clinic,
        $this->patient,
        $this->receptionist
    );
});

it('creates a consultation using the appointment patient and authenticated doctor', function (): void {
    $response = $this->actingAs($this->doctor, 'sanctum')->postJson('/api/consultations', [
        'appointment_id' => $this->appointment->id,
        'diagnosis' => 'Seasonal allergy',
        'notes' => 'Symptoms began yesterday.',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.appointment_id', $this->appointment->id)
        ->assertJsonPath('data.patient.id', $this->patient->id)
        ->assertJsonPath('data.doctor.id', $this->doctor->id)
        ->assertJsonPath('data.doctor.specialty', null)
        ->assertJsonPath('data.clinic.name', 'Consultation Clinic')
        ->assertJsonPath('data.appointment.id', $this->appointment->id)
        ->assertJsonPath('data.completed', false);

    $this->assertDatabaseHas('consultations', [
        'clinic_id' => $this->clinic->id,
        'appointment_id' => $this->appointment->id,
        'patient_id' => $this->patient->id,
        'doctor_id' => $this->doctor->id,
    ]);
});

it('rejects duplicate consultations, invalid appointments, and client patient overrides', function (): void {
    $payload = [
        'appointment_id' => $this->appointment->id,
        'diagnosis' => 'Diagnosis',
    ];

    $this->actingAs($this->doctor, 'sanctum')
        ->postJson('/api/consultations', $payload)
        ->assertCreated();

    $this->postJson('/api/consultations', $payload)->assertStatus(409);

    $this->postJson('/api/consultations', [
        ...$payload,
        'appointment_id' => (string) Illuminate\Support\Str::uuid(),
    ])->assertUnprocessable();

    $this->postJson('/api/consultations', [
        ...$payload,
        'patient_id' => $this->patient->id,
    ])->assertUnprocessable();
});

it('rejects cancelled appointments and cross-clinic appointment access', function (): void {
    $cancelled = createConsultationFixtureAppointment(
        $this->clinic,
        $this->patient,
        $this->receptionist,
        ['status' => 'cancelled']
    );

    $this->actingAs($this->doctor, 'sanctum')
        ->postJson('/api/consultations', [
            'appointment_id' => $cancelled->id,
            'diagnosis' => 'Diagnosis',
        ])->assertStatus(409);

    $otherClinic = Clinic::create(['name' => 'Other Clinic']);
    $otherReceptionist = createConsultationFixtureUser($otherClinic, 'other-receptionist', true, 'receptionist');
    $otherPatient = createConsultationFixturePatient($otherClinic, '22345678901234');
    $otherAppointment = createConsultationFixtureAppointment($otherClinic, $otherPatient, $otherReceptionist);

    $this->postJson('/api/consultations', [
        'appointment_id' => $otherAppointment->id,
        'diagnosis' => 'Diagnosis',
    ])->assertUnprocessable();
});

it('rejects unauthenticated, non-doctor, and inactive doctor requests', function (): void {
    $this->postJson('/api/consultations', [
        'appointment_id' => $this->appointment->id,
        'diagnosis' => 'Diagnosis',
    ])->assertUnauthorized();

    $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/consultations', [
            'appointment_id' => $this->appointment->id,
            'diagnosis' => 'Diagnosis',
        ])->assertForbidden();

    $inactiveDoctor = createConsultationFixtureUser($this->clinic, 'inactive-doctor', false, 'doctor');

    $this->actingAs($inactiveDoctor, 'sanctum')
        ->postJson('/api/consultations', [
            'appointment_id' => $this->appointment->id,
            'diagnosis' => 'Diagnosis',
        ])->assertForbidden();
});

it('blocks inactive owners and receptionists from appointment routes', function (): void {
    $inactiveOwner = createConsultationFixtureUser($this->clinic, 'inactive-owner', false, 'owner');
    $inactiveReceptionist = createConsultationFixtureUser(
        $this->clinic,
        'inactive-receptionist',
        false,
        'receptionist'
    );

    $this->actingAs($inactiveOwner, 'sanctum')
        ->getJson('/api/appointments')
        ->assertForbidden()
        ->assertJsonPath('success', false);

    $this->actingAs($inactiveReceptionist, 'sanctum')
        ->postJson('/api/appointments', [
            'patient_id' => $this->patient->id,
            'appointment_date' => now()->addDay()->toDateString(),
            'appointment_time' => '10:00',
            'consultation_fee' => 100,
        ])->assertForbidden()
        ->assertJsonPath('success', false);
});

it('preserves appointment access for active owners and receptionists and denies doctors by role', function (): void {
    $owner = createConsultationFixtureUser($this->clinic, 'active-owner', true, 'owner');
    $this->doctor->update(['specialty' => 'Cardiology']);
    createConsultationFixture($this->clinic, $this->doctor, $this->patient, $this->appointment);

    $this->actingAs($owner, 'sanctum')
        ->getJson('/api/appointments')
        ->assertOk()
        ->assertJsonPath('data.0.clinic.name', 'Consultation Clinic')
        ->assertJsonPath('data.0.patient.name', 'Test Patient')
        ->assertJsonPath('data.0.created_by.name', 'Receptionist')
        ->assertJsonPath('data.0.doctor.specialty', 'Cardiology');

    $this->getJson('/api/patients')
        ->assertOk()
        ->assertJsonPath('data.0.clinic.name', 'Consultation Clinic');

    $users = $this->getJson('/api/users')->assertOk()
        ->assertJsonPath('data.0.clinic.name', 'Consultation Clinic');
    $users->assertJsonMissingPath('data.0.password')
        ->assertJsonMissingPath('data.0.remember_token')
        ->assertJsonMissingPath('data.0.syndicate_card_number');

    $this->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.clinic.name', 'Consultation Clinic');

    $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/appointments', [
            'patient_id' => $this->patient->id,
            'appointment_date' => now()->addDay()->toDateString(),
            'appointment_time' => '10:00',
            'consultation_fee' => 100,
        ])->assertCreated()
        ->assertJsonPath('data.clinic.name', 'Consultation Clinic')
        ->assertJsonPath('data.patient.name', 'Test Patient');

    $this->actingAs($this->doctor, 'sanctum')
        ->getJson('/api/appointments')
        ->assertForbidden();
});

it('updates diagnosis and notes but rejects changes after appointment completion', function (): void {
    $consultation = createConsultationFixture($this->clinic, $this->doctor, $this->patient, $this->appointment);

    $this->actingAs($this->doctor, 'sanctum')
        ->patchJson('/api/consultations/'.$consultation->id, [
            'diagnosis' => 'Updated diagnosis',
            'notes' => 'Updated note',
        ])->assertOk()
        ->assertJsonPath('data.diagnosis', 'Updated diagnosis');

    $this->appointment->forceFill([
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $this->patchJson('/api/consultations/'.$consultation->id, [
        'notes' => 'This must not save',
    ])->assertStatus(409);
});

it('hides consultations belonging to another clinic or doctor', function (): void {
    $consultation = createConsultationFixture($this->clinic, $this->doctor, $this->patient, $this->appointment);

    $otherDoctor = createConsultationFixtureUser($this->clinic, 'other-doctor', true, 'doctor');
    $this->actingAs($otherDoctor, 'sanctum')
        ->getJson('/api/consultations/'.$consultation->id)
        ->assertNotFound();

    $otherClinic = Clinic::create(['name' => 'External Clinic']);
    $externalDoctor = createConsultationFixtureUser($otherClinic, 'external-doctor', true, 'doctor');
    $this->actingAs($externalDoctor, 'sanctum')
        ->getJson('/api/consultations/'.$consultation->id)
        ->assertNotFound();
});

it('completes the consultation and updates appointment state atomically', function (): void {
    $consultation = createConsultationFixture($this->clinic, $this->doctor, $this->patient, $this->appointment);

    $this->actingAs($this->doctor, 'sanctum')
        ->postJson('/api/consultations/'.$consultation->id.'/complete')
        ->assertOk()
        ->assertJsonPath('data.completed', true);

    $this->assertDatabaseHas('appointments', [
        'id' => $this->appointment->id,
        'status' => 'completed',
    ]);
    expect($this->appointment->fresh()->completed_at)->not->toBeNull();

    $this->postJson('/api/consultations/'.$consultation->id.'/complete')
        ->assertStatus(409);
});

it('rolls back appointment completion if saving the appointment fails', function (): void {
    $consultation = createConsultationFixture($this->clinic, $this->doctor, $this->patient, $this->appointment);

    Appointment::updated(function (Appointment $appointment): void {
        if ($appointment->status === 'completed') {
            throw new RuntimeException('Simulated appointment update failure.');
        }
    });

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->doctor, 'sanctum')
        ->postJson('/api/consultations/'.$consultation->id.'/complete'))
        ->toThrow(RuntimeException::class);

    $this->assertDatabaseHas('appointments', [
        'id' => $this->appointment->id,
        'status' => 'in_consultation',
        'completed_at' => null,
    ]);
});

it('requires a non-empty diagnosis before completion', function (): void {
    $consultation = createConsultationFixture(
        $this->clinic,
        $this->doctor,
        $this->patient,
        $this->appointment,
        ['diagnosis' => '   ']
    );

    $this->actingAs($this->doctor, 'sanctum')
        ->postJson('/api/consultations/'.$consultation->id.'/complete')
        ->assertUnprocessable();

    expect($this->appointment->fresh()->status)->toBe('in_consultation');
});

it('does not allow generic appointment endpoints to complete or reopen appointments', function (): void {
    $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/appointments', [
            'patient_id' => $this->patient->id,
            'user_id' => $this->receptionist->id,
            'appointment_date' => now()->addDay()->toDateString(),
            'appointment_time' => '10:00',
            'consultation_fee' => 100,
            'status' => 'completed',
        ])->assertUnprocessable();

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'status' => 'completed',
    ])->assertUnprocessable();

    $this->appointment->forceFill([
        'status' => 'completed',
        'completed_at' => now(),
    ])->save();

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'appointment_date' => now()->addDay()->toDateString(),
    ])->assertStatus(409);
});

it('rejects appointments that reference patients from another clinic on create and update', function (): void {
    $otherClinic = Clinic::create(['name' => 'Appointment Isolation Clinic']);
    $foreignPatient = createConsultationFixturePatient($otherClinic, '92345678901234');
    $payload = [
        'patient_id' => $foreignPatient->id,
        'appointment_date' => now()->addDay()->toDateString(),
        'appointment_time' => '10:00',
        'consultation_fee' => 100,
    ];

    $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/appointments', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'patient_id' => $foreignPatient->id,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    expect($this->appointment->fresh()->patient_id)->toBe($this->patient->id);
});

it('rejects null values for non-null appointment columns while allowing partial updates', function (): void {
    $this->actingAs($this->receptionist, 'sanctum')
        ->putJson('/api/appointments/'.$this->appointment->id, [
            'appointment_date' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors('appointment_date');

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'appointment_time' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors('appointment_time');

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'consultation_fee' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors('consultation_fee');

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'status' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors('status');

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'appointment_time' => '10:30',
    ])->assertOk();

    expect($this->appointment->fresh()->appointment_time)->toStartWith('10:30');
});

it('derives appointment creator from the authenticated employee and rejects client assignment', function (): void {
    $otherEmployee = createConsultationFixtureUser($this->clinic, 'other-employee', true, 'receptionist');
    $payload = [
        'patient_id' => $this->patient->id,
        'appointment_date' => now()->addDay()->toDateString(),
        'appointment_time' => '10:00',
        'consultation_fee' => 100,
    ];

    $response = $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/appointments', $payload)
        ->assertCreated();

    $this->assertDatabaseHas('appointments', [
        'id' => $response->json('data.id'),
        'user_id' => $this->receptionist->id,
    ]);

    $this->postJson('/api/appointments', [...$payload, 'user_id' => $otherEmployee->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user_id');

    $this->putJson('/api/appointments/'.$this->appointment->id, [
        'user_id' => $otherEmployee->id,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('user_id');

    expect($this->appointment->fresh()->user_id)->toBe($this->receptionist->id);
});

it('rejects a direct appointment service attempt to complete an appointment', function (): void {
    $this->actingAs($this->receptionist, 'sanctum');

    expect(fn () => app(AppointmentService::class)->updateAppointment(
        $this->appointment->id,
        ['status' => 'completed']
    ))->toThrow(Symfony\Component\HttpKernel\Exception\ConflictHttpException::class);

    expect($this->appointment->fresh()->status)->toBe('in_consultation')
        ->and($this->appointment->fresh()->completed_at)->toBeNull();
});

it('does not change consultation ownership fields passed directly to the service', function (): void {
    $consultation = createConsultationFixture($this->clinic, $this->doctor, $this->patient, $this->appointment);
    $otherClinic = Clinic::create(['name' => 'Consultation Service Isolation Clinic']);
    $otherDoctor = createConsultationFixtureUser($otherClinic, 'foreign-doctor', true, 'doctor');
    $otherPatient = createConsultationFixturePatient($otherClinic, '82345678901234');
    $otherAppointment = createConsultationFixtureAppointment($otherClinic, $otherPatient, $otherDoctor);

    app(TenantContext::class)->setClinicId((string) $this->clinic->id);

    $updated = app(ConsultationService::class)->update($this->doctor, $consultation->id, [
        'diagnosis' => 'Updated through service',
        'clinic_id' => $otherClinic->id,
        'appointment_id' => $otherAppointment->id,
        'patient_id' => $otherPatient->id,
        'doctor_id' => $otherDoctor->id,
    ]);

    expect($updated->diagnosis)->toBe('Updated through service')
        ->and($updated->clinic_id)->toBe($this->clinic->id)
        ->and($updated->appointment_id)->toBe($this->appointment->id)
        ->and($updated->patient_id)->toBe($this->patient->id)
        ->and($updated->doctor_id)->toBe($this->doctor->id);
});

function createConsultationFixtureUser(Clinic $clinic, string $username, bool $active, string $role): User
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

function createConsultationFixturePatient(Clinic $clinic, string $nationalId): Patient
{
    return Patient::create([
        'clinic_id' => $clinic->id,
        'name' => 'Test Patient',
        'national_id' => $nationalId,
        'phone' => '01000000099',
    ]);
}

function createConsultationFixture(
    Clinic $clinic,
    User $doctor,
    Patient $patient,
    Appointment $appointment,
    array $overrides = []
): Consultation {
    return $appointment->consultation()->create(array_merge([
        'clinic_id' => $clinic->id,
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'diagnosis' => 'Test diagnosis',
        'notes' => null,
    ], $overrides));
}

function createConsultationFixtureAppointment(
    Clinic $clinic,
    Patient $patient,
    User $creator,
    array $overrides = []
): Appointment {
    return Appointment::create(array_merge([
        'clinic_id' => $clinic->id,
        'patient_id' => $patient->id,
        'user_id' => $creator->id,
        'appointment_date' => now()->toDateString(),
        'appointment_time' => '09:00:00',
        'consultation_fee' => 100,
        'status' => 'in_consultation',
    ], $overrides));
}
