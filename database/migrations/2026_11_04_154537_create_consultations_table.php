<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('consultations', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('clinic_id')->constrained('clinics')->restrictOnDelete();

            $table->foreignUuid('appointment_id')
                ->constrained('appointments')
                ->restrictOnDelete();
            $table->unique('appointment_id');

            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();

            $table->foreignUuid('doctor_id')->constrained('users')->restrictOnDelete();

            $table->text('diagnosis');

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['clinic_id', 'patient_id']);
            $table->index(['clinic_id', 'doctor_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consultations');
    }
};
