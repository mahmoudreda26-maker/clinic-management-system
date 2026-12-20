<?php

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('has the final module schema without legacy prescription columns', function (): void {
    expect(Schema::hasColumn('appointments', 'completed_at'))->toBeTrue()
        ->and(Schema::hasColumn('consultations', 'appointment_id'))->toBeTrue()
        ->and(Schema::hasColumn('prescriptions', 'medication_name'))->toBeFalse()
        ->and(Schema::hasColumn('prescriptions', 'dose'))->toBeFalse()
        ->and(Schema::hasColumn('prescriptions', 'quantity'))->toBeFalse();

    $itemColumns = collect(Schema::getColumns('prescription_items'));

    foreach (['frequency', 'duration'] as $requiredColumn) {
        expect($itemColumns->firstWhere('name', $requiredColumn)['nullable'])->toBeFalse();
    }

    $consultationAppointment = collect(Schema::getColumns('consultations'))
        ->firstWhere('name', 'appointment_id');

    expect($consultationAppointment['nullable'])->toBeFalse();
});

beforeEach(function (): void {
    $this->clinic = Clinic::create(['name' => 'Test Clinic']);

    $this->doctor = User::create([
        'clinic_id' => $this->clinic->id,
        'name' => 'Test Doctor',
        'username' => 'test-doctor',
        'email' => 'doctor@example.test',
        'phone' => '01000000001',
        'password' => 'password',
        'role' => 'doctor',
        'is_active' => true,
    ]);

    $this->receptionist = User::create([
        'clinic_id' => $this->clinic->id,
        'name' => 'Test Receptionist',
        'username' => 'test-receptionist',
        'email' => 'receptionist@example.test',
        'phone' => '01000000002',
        'password' => 'password',
        'role' => 'receptionist',
        'is_active' => true,
    ]);

    $this->patient = Patient::create([
        'clinic_id' => $this->clinic->id,
        'name' => 'Test Patient',
        'national_id' => '12345678901234',
        'phone' => '01000000003',
    ]);

    $this->appointment = Appointment::create([
        'clinic_id' => $this->clinic->id,
        'patient_id' => $this->patient->id,
        'user_id' => $this->receptionist->id,
        'appointment_date' => now()->toDateString(),
        'appointment_time' => '09:00:00',
        'consultation_fee' => 100,
        'status' => 'in_consultation',
    ]);
});

it('generates UUIDs and exposes the approved consultation relationships', function (): void {
    $consultation = $this->appointment->consultation()->create([
        'clinic_id' => $this->clinic->id,
        'patient_id' => $this->patient->id,
        'doctor_id' => $this->doctor->id,
        'diagnosis' => 'Test diagnosis',
        'notes' => null,
    ]);

    $prescription = $consultation->prescription()->create([
        'clinic_id' => $this->clinic->id,
    ]);

    expect(Str::isUuid($this->appointment->id))->toBeTrue()
        ->and(Str::isUuid($consultation->id))->toBeTrue()
        ->and(Str::isUuid($prescription->id))->toBeTrue()
        ->and($consultation->appointment->is($this->appointment))->toBeTrue()
        ->and($consultation->patient->is($this->patient))->toBeTrue()
        ->and($consultation->doctor->is($this->doctor))->toBeTrue()
        ->and($consultation->clinic->is($this->clinic))->toBeTrue()
        ->and($this->appointment->consultation->is($consultation))->toBeTrue()
        ->and($consultation->prescription->is($prescription))->toBeTrue()
        ->and($prescription->consultation->is($consultation))->toBeTrue()
        ->and($prescription->clinic->is($this->clinic))->toBeTrue();
});

it('enforces one consultation per appointment and one prescription per consultation', function (): void {
    $consultation = $this->appointment->consultation()->create([
        'clinic_id' => $this->clinic->id,
        'patient_id' => $this->patient->id,
        'doctor_id' => $this->doctor->id,
        'diagnosis' => 'Test diagnosis',
    ]);

    expect(fn () => $this->appointment->consultation()->create([
        'clinic_id' => $this->clinic->id,
        'patient_id' => $this->patient->id,
        'doctor_id' => $this->doctor->id,
        'diagnosis' => 'Duplicate consultation',
    ]))->toThrow(QueryException::class);

    $consultation->prescription()->create(['clinic_id' => $this->clinic->id]);

    expect(fn () => Prescription::create([
        'clinic_id' => $this->clinic->id,
        'consultation_id' => $consultation->id,
    ]))->toThrow(QueryException::class);
});

it('supports multiple UUID medication items per prescription and enforces the foreign key', function (): void {
    $consultation = $this->appointment->consultation()->create([
        'clinic_id' => $this->clinic->id,
        'patient_id' => $this->patient->id,
        'doctor_id' => $this->doctor->id,
        'diagnosis' => 'Test diagnosis',
    ]);

    $prescription = $consultation->prescription()->create([
        'clinic_id' => $this->clinic->id,
    ]);

    $prescription->items()->createMany([
        [
            'clinic_id' => $this->clinic->id,
            'medication_name' => 'Medicine A',
            'dose' => '10 mg',
            'frequency' => 'Twice daily',
            'duration' => '7 days',
            'quantity' => 14,
        ],
        [
            'clinic_id' => $this->clinic->id,
            'medication_name' => 'Medicine B',
            'dose' => '5 mg',
            'frequency' => 'Once daily',
            'duration' => '5 days',
            'quantity' => 5,
            'instructions' => 'Take with food',
        ],
    ]);

    expect($prescription->items)->toHaveCount(2)
        ->and(Str::isUuid($prescription->items->first()->id))->toBeTrue()
        ->and($prescription->items->first()->prescription->is($prescription))->toBeTrue();

    expect(fn () => PrescriptionItem::create([
        'clinic_id' => $this->clinic->id,
        'prescription_id' => (string) Str::uuid(),
        'medication_name' => 'Invalid',
        'dose' => '1 mg',
        'frequency' => 'Once daily',
        'duration' => '1 day',
        'quantity' => 1,
    ]))->toThrow(QueryException::class);
});
