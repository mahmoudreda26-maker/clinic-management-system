<?php

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->clinic = invoiceFixtureClinic('Billing Clinic');
    $this->owner = invoiceFixtureUser($this->clinic, 'owner', 'invoice-owner');
    $this->receptionist = invoiceFixtureUser($this->clinic, 'receptionist', 'invoice-receptionist');
    $this->doctor = invoiceFixtureUser($this->clinic, 'doctor', 'invoice-doctor');
    $this->patient = invoiceFixturePatient($this->clinic, '12345678901234');
    $this->appointment = invoiceFixtureAppointment($this->clinic, $this->patient, $this->receptionist);
    $this->appointment->update(['status' => 'completed']);
    invoiceFixtureConsultation($this->appointment, $this->clinic, $this->patient, $this->doctor);
});

it('creates a draft invoice using a snapshot fee and consultation doctor', function (): void {
    $response = $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/invoices', ['appointment_id' => $this->appointment->id]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.total_amount', '125.50')
        ->assertJsonPath('data.patient.id', $this->patient->id)
        ->assertJsonPath('data.doctor.id', $this->doctor->id)
        ->assertJsonPath('data.clinic.name', 'Billing Clinic')
        ->assertJsonPath('data.appointment.appointment_date', $this->appointment->appointment_date)
        ->assertJsonPath('data.items.0.amount', '125.50');

    expect($response->json('data.invoice_number'))->toMatch('/^INV-\d{6}-001$/');
    $this->appointment->update(['consultation_fee' => 200]);
    expect((string) Invoice::firstOrFail()->items()->firstOrFail()->amount)->toBe('125.50');
});

it('rejects incomplete appointments and appointments without consultation', function (): void {
    $pending = invoiceFixtureAppointment($this->clinic, $this->patient, $this->receptionist);
    $this->actingAs($this->owner, 'sanctum')
        ->postJson('/api/invoices', ['appointment_id' => $pending->id])
        ->assertStatus(409);

    $withoutConsultation = invoiceFixtureAppointment($this->clinic, $this->patient, $this->receptionist, [
        'status' => 'completed',
    ]);
    $this->postJson('/api/invoices', ['appointment_id' => $withoutConsultation->id])->assertNotFound();

    $zeroFee = invoiceFixtureAppointment($this->clinic, $this->patient, $this->receptionist, [
        'status' => 'completed',
        'consultation_fee' => 0,
    ]);
    invoiceFixtureConsultation($zeroFee, $this->clinic, $this->patient, $this->doctor);
    $this->postJson('/api/invoices', ['appointment_id' => $zeroFee->id])->assertUnprocessable();
});

it('hides appointments from other clinics and rejects client supplied fields', function (): void {
    $otherClinic = invoiceFixtureClinic('Other Clinic');
    $otherUser = invoiceFixtureUser($otherClinic, 'receptionist', 'other-receptionist');
    $otherPatient = invoiceFixturePatient($otherClinic, '22345678901234');
    $otherAppointment = invoiceFixtureAppointment($otherClinic, $otherPatient, $otherUser, ['status' => 'completed']);

    $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/invoices', ['appointment_id' => $otherAppointment->id])
        ->assertNotFound();

    $this->postJson('/api/invoices', [
        'appointment_id' => $this->appointment->id,
        'clinic_id' => $this->clinic->id,
    ])->assertUnprocessable();
    $this->postJson('/api/invoices', [
        'appointment_id' => $this->appointment->id,
        'patient_id' => $this->patient->id,
    ])->assertUnprocessable();
    $this->postJson('/api/invoices', [
        'appointment_id' => $this->appointment->id,
        'amount' => 1,
    ])->assertUnprocessable();
});

it('prevents duplicate invoices and generates sequential numbers', function (): void {
    $numberedAppointment = invoiceFixtureAppointment($this->clinic, $this->patient, $this->receptionist);
    Invoice::create([
        'clinic_id' => $this->clinic->id,
        'invoice_number' => 'INV-'.now()->format('dmy').'-007',
        'appointment_id' => $numberedAppointment->id,
        'patient_id' => $this->patient->id,
        'total_amount' => 10,
        'status' => 'draft',
    ]);

    $this->actingAs($this->receptionist, 'sanctum')
        ->postJson('/api/invoices', ['appointment_id' => $this->appointment->id])
        ->assertCreated();
    expect(Invoice::query()->where('appointment_id', $this->appointment->id)->value('invoice_number'))
        ->toBe('INV-'.now()->format('dmy').'-008');
    $this->postJson('/api/invoices', ['appointment_id' => $this->appointment->id])->assertStatus(409);

    $secondAppointment = invoiceFixtureAppointment($this->clinic, $this->patient, $this->receptionist, [
        'status' => 'completed',
        'consultation_fee' => 75,
    ]);
    invoiceFixtureConsultation($secondAppointment, $this->clinic, $this->patient, $this->doctor);

    $second = $this->postJson('/api/invoices', ['appointment_id' => $secondAppointment->id])->assertCreated();
    expect($second->json('data.invoice_number'))
        ->toBe('INV-'.now()->format('dmy').'-009');
});

function invoiceFixtureClinic(string $name): Clinic
{
    return Clinic::create(['name' => $name]);
}

function invoiceFixtureUser(Clinic $clinic, string $role, string $username): User
{
    return User::create([
        'clinic_id' => $clinic->id,
        'name' => $username,
        'username' => $username,
        'email' => $username.'@example.test',
        'password' => 'password',
        'role' => $role,
        'is_active' => true,
    ]);
}

function invoiceFixturePatient(Clinic $clinic, string $nationalId): Patient
{
    return Patient::create([
        'clinic_id' => $clinic->id,
        'name' => 'Invoice Test Patient',
        'national_id' => $nationalId,
    ]);
}

function invoiceFixtureAppointment(Clinic $clinic, Patient $patient, User $user, array $overrides = []): Appointment
{
    return Appointment::create(array_merge([
        'clinic_id' => $clinic->id,
        'patient_id' => $patient->id,
        'user_id' => $user->id,
        'appointment_date' => now()->toDateString(),
        'appointment_time' => '09:00:00',
        'consultation_fee' => 125.50,
        'status' => 'pending',
    ], $overrides));
}

function invoiceFixtureConsultation(Appointment $appointment, Clinic $clinic, Patient $patient, User $doctor): void
{
    $appointment->consultation()->create([
        'clinic_id' => $clinic->id,
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'diagnosis' => 'Fixture diagnosis',
    ]);
}
