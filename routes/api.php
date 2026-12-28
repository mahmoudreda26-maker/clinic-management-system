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

// Authentication
Route::prefix('auth')->group(function () {

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'tenant'])->group(function () {

        Route::get('/me', [AuthController::class, 'me']);

        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Patient Viewing - Owner & Receptionist
Route::middleware(['auth:sanctum', 'tenant', 'role:owner,receptionist'])
    ->prefix('patients')
    ->controller(PatientController::class)
    ->group(function () {

        Route::get('/', 'getAllPatients');
        Route::get('/search', 'search');
        Route::get('/{patientId}', 'getPatientById');
    });

// Patient Management - Receptionist Only
Route::middleware(['auth:sanctum', 'tenant', 'role:receptionist'])
    ->prefix('patients')
    ->controller(PatientController::class)
    ->group(function () {

        Route::post('/', 'createPatient');
        Route::put('/{patientId}', 'updatePatient');
        Route::delete('/{patientId}', 'deletePatient');
    });

// User Management - Owner Only
Route::middleware(['auth:sanctum', 'tenant', 'role:owner'])
    ->prefix('users')
    ->controller(UserManagementController::class)
    ->group(function () {

        Route::get('/', 'getAllUsers');
        Route::get('/{userId}', 'getUserById');
        Route::post('/', 'createUser');
        Route::put('/{userId}', 'updateUser');
        Route::delete('/{userId}', 'deleteUser');
    });

// Appointments - Owner & Receptionist
Route::middleware(['auth:sanctum', 'tenant', 'role:owner,receptionist'])
    ->prefix('appointments')
    ->controller(AppointmentController::class)
    ->group(function () {

        Route::get('/', 'getAllAppointments');
        Route::get('/{appointmentId}', 'getAppointmentId');
        Route::post('/', 'createAppointment');
        Route::put('/{appointmentId}', 'updateAppointment');
        Route::delete('/{appointmentId}', 'deleteAppointment');
    });

// Consultations - Doctor Only
Route::middleware(['auth:sanctum', 'tenant', 'role:doctor'])
    ->prefix('consultations')
    ->controller(ConsultationController::class)
    ->group(function () {

        Route::post('/', 'store');
        Route::get('/{consultationId}', 'show');
        Route::patch('/{consultationId}', 'update');
        Route::post('/{consultationId}/complete', 'complete');
    });

// Prescriptions - Doctor Only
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

// Invoices - Owner & Receptionist
Route::middleware(['auth:sanctum', 'tenant', 'role:owner,receptionist'])
    ->prefix('invoices')
    ->controller(InvoiceController::class)
    ->group(function () {

        Route::get('/', 'index');
        Route::post('/', 'store');
    });

// Profile - Authenticated Users
Route::middleware(['auth:sanctum', 'tenant'])
    ->prefix('profile')
    ->controller(ProfileController::class)
    ->group(function () {

        Route::get('/', 'show');
        Route::match(['put', 'patch'], '/', 'update');
    });

// Doctors - Authenticated Users
Route::middleware(['auth:sanctum', 'tenant' , 'role:owner,receptionist'])
    ->prefix('doctors')
    ->controller(UserManagementController::class)
    ->group(function () {
        Route::get('/', 'index');
    });
