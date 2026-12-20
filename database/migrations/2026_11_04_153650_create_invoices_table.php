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
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->string('invoice_number');
            $table->foreignUuid('appointment_id')
                ->unique()
                ->constrained('appointments')
                ->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->enum('status', ['draft', 'paid', 'locked', 'refunded'])->default('draft');
            $table->timestamps();

            $table->unique(['clinic_id', 'invoice_number']);
            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'patient_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
