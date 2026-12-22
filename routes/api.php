<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Billing\InvoiceController;
use App\Http\Controllers\Api\Consultation\ConsultationController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\Prescription\PrescriptionController;
use App\Http\Controllers\Api\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'tenant'])->group(function () {

        Route::get('/me', [AuthController::class, 'me']);

        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', 'tenant', 'role:owner'])->group(function () {

    // Patients
    Route::prefix('patients')->controller(PatientController::class)->group(function () {
        Route::get('/', 'getAllPatients');
        Route::get('/{patientId}', 'getPatientById');
        Route::post('/', 'createPatient');
        Route::put('/{patientId}', 'updatePatient');
        Route::delete('/{patientId}', 'deletePatient');
    });

    // UserManagement
    Route::prefix('users')->controller(UserManagementController::class)->group(function () {
        Route::get('/', 'getAllUsers');
        Route::get('/{userId}', 'getUserById');
        Route::post('/', 'createUser');
        Route::put('/{userId}', 'updateUser');
        Route::delete('/{userId}', 'deleteUser');
    });
});

Route::middleware(['auth:sanctum', 'tenant'])
    ->match(['put', 'patch'], '/profile', [ProfileController::class, 'update']);

Route::middleware(['auth:sanctum', 'tenant', 'role:owner,receptionist'])->group(function () {

    Route::prefix('appointments')->controller(AppointmentController::class)->group(function () {
        Route::get('/', 'getAllAppointments');
        Route::get('/{appointmentId}', 'getAppointmentId');
        Route::post('/', 'createAppointment');
        Route::put('/{appointmentId}', 'updateAppointment');
        Route::delete('/{appointmentId}', 'deleteAppointment');
    });
});

Route::middleware(['auth:sanctum', 'tenant', 'role:doctor'])
    ->prefix('consultations')
    ->controller(ConsultationController::class)
    ->group(function () {
        Route::post('/', 'store');
        Route::get('/{consultationId}', 'show');
        Route::patch('/{consultationId}', 'update');
        Route::post('/{consultationId}/complete', 'complete');
    });

Route::middleware(['auth:sanctum', 'tenant', 'role:doctor'])->group(function () {
    Route::post(
        '/consultations/{consultationId}/prescription',
        [PrescriptionController::class, 'store']
    );
    Route::get(
        '/consultations/{consultationId}/prescription',
        [PrescriptionController::class, 'show']
    );
    Route::patch(
        '/prescriptions/{prescriptionId}',
        [PrescriptionController::class, 'update']
    );
});

Route::middleware(['auth:sanctum', 'tenant', 'role:owner,receptionist'])
    ->post('/invoices', [InvoiceController::class, 'store']);
