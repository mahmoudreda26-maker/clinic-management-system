<?php

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function profileUser(Clinic $clinic, string $suffix): User
{
    return User::create([
        'clinic_id' => $clinic->id,
        'name' => 'Profile '.$suffix,
        'username' => 'profile-'.$suffix,
        'email' => 'profile-'.$suffix.'@example.test',
        'password' => 'OldPassword1!',
        'role' => 'owner',
        'is_active' => true,
    ]);
}

it('updates only the authenticated user profile and returns safe profile fields', function (): void {
    $clinic = Clinic::create(['name' => 'Profile Clinic']);
    $user = profileUser($clinic, 'current');
    $other = profileUser($clinic, 'other');

    $this->actingAs($user, 'sanctum')->patchJson('/api/profile', [
        'name' => 'Updated Profile',
        'email' => 'updated@example.test',
        'national_id' => '00123456789012',
        'role' => 'doctor',
        'clinic_id' => 'attacker-clinic',
        'is_active' => false,
    ])->assertUnprocessable()->assertJsonValidationErrors(['role', 'clinic_id', 'is_active']);

    expect($user->fresh()->name)->toBe('Profile current');

    $this->patchJson('/api/profile', [
        'name' => 'Updated Profile',
        'email' => 'updated@example.test',
        'national_id' => '00123456789012',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Updated Profile')
        ->assertJsonPath('data.email', 'updated@example.test')
        ->assertJsonPath('data.national_id', '00123456789012')
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.clinic_id');

    $this->patchJson('/api/profile', [
        'email' => 'updated@example.test',
    ])->assertOk()->assertJsonPath('data.email', 'updated@example.test');

    expect($other->fresh()->name)->toBe('Profile other');
});

it('rejects another user email and invalid national ids', function (): void {
    $clinic = Clinic::create(['name' => 'Profile Validation Clinic']);
    $user = profileUser($clinic, 'validation');
    $other = profileUser($clinic, 'duplicate');

    $this->actingAs($user, 'sanctum')->patchJson('/api/profile', [
        'email' => $other->email,
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->patchJson('/api/profile', [
        'national_id' => '1234567890123x',
    ])->assertUnprocessable()->assertJsonValidationErrors('national_id');
});

it('hashes a supplied password and leaves it unchanged when omitted', function (): void {
    $clinic = Clinic::create(['name' => 'Profile Password Clinic']);
    $user = profileUser($clinic, 'password');
    $oldHash = $user->password;

    $this->actingAs($user, 'sanctum')->patchJson('/api/profile', [
        'name' => 'Password Updated Name',
    ])->assertOk();

    expect($user->fresh()->password)->toBe($oldHash);

    $this->patchJson('/api/profile', [
        'password' => 'NewPassword1!a',
    ])->assertOk()->assertJsonMissingPath('data.password');

    expect(Hash::check('NewPassword1!a', $user->fresh()->password))->toBeTrue();
});

it('requires authentication', function (): void {
    $this->patchJson('/api/profile', ['name' => 'Unauthenticated'])
        ->assertUnauthorized();
});
