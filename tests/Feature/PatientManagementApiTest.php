<?php

use App\Models\Clinic;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function patientManagementOwner(Clinic $clinic, string $suffix = 'one'): User
{
    return User::create([
        'clinic_id' => $clinic->id,
        'name' => 'Clinic Owner',
        'username' => 'owner-'.$suffix,
        'email' => 'owner-'.$suffix.'@example.test',
        'phone' => '011'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'password',
        'role' => 'owner',
        'is_active' => true,
    ]);
}

it('requires a unique non-null national id when creating a patient and rejects address when the column is absent', function (): void {
    $clinic = Clinic::create(['name' => 'Patient Clinic']);
    $owner = patientManagementOwner($clinic);

    $this->actingAs($owner, 'sanctum')->postJson('/api/patients', [
        'name' => 'Patient One',
        'phone' => '01000000000',
    ])->assertUnprocessable()->assertJsonValidationErrors('national_id');

    $this->postJson('/api/patients', [
        'name' => 'Patient One',
        'phone' => '01000000000',
        'national_id' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors('national_id');

    $this->postJson('/api/patients', [
        'name' => 'Patient One',
        'phone' => '01000000000',
        'national_id' => '12345678901234',
        'address' => 'Clinic street',
    ])->assertUnprocessable()->assertJsonValidationErrors('address');

    Patient::create([
        'clinic_id' => $clinic->id,
        'name' => 'Existing Patient',
        'national_id' => '12345678901234',
    ]);

    $this->postJson('/api/patients', [
        'name' => 'Duplicate Patient',
        'phone' => '01000000001',
        'national_id' => '12345678901234',
    ])->assertUnprocessable()->assertJsonValidationErrors('national_id');
});

it('persists address when the patients table has an address column', function (): void {
    Schema::table('patients', function (Blueprint $table): void {
        $table->string('address')->nullable();
    });

    $clinic = Clinic::create(['name' => 'Address Clinic']);
    $owner = patientManagementOwner($clinic, 'address');

    $this->actingAs($owner, 'sanctum')->postJson('/api/patients', [
        'name' => 'Patient Address',
        'phone' => '01000000002',
        'national_id' => '22345678901234',
        'address' => 'Clinic street',
    ])->assertOk();

    $this->assertDatabaseHas('patients', [
        'clinic_id' => $clinic->id,
        'national_id' => '22345678901234',
        'address' => 'Clinic street',
    ]);
});

it('keeps patient reads and updates scoped to the authenticated clinic', function (): void {
    $clinic = Clinic::create(['name' => 'Current Clinic']);
    $otherClinic = Clinic::create(['name' => 'Other Clinic']);
    $owner = patientManagementOwner($clinic, 'tenant');
    $patient = Patient::create([
        'clinic_id' => $otherClinic->id,
        'name' => 'Other Clinic Patient',
        'national_id' => '32345678901234',
    ]);

    $this->actingAs($owner, 'sanctum')
        ->getJson('/api/patients/'.$patient->id)
        ->assertNotFound();

    $this->putJson('/api/patients/'.$patient->id, [
        'name' => 'Attempted Change',
    ])->assertNotFound();

    expect($patient->fresh()->name)->toBe('Other Clinic Patient');
});
