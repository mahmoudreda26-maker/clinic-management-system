<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\Concerns\ClinicTestSeeder;
use RuntimeException;

class InvoiceSeeder extends ClinicTestSeeder
{
    public function run(): void
    {
        $this->seedInvoice(ClinicSeeder::SMILE_ID, '10000000000001', '2027-01-05', '09:00', 'SMILE-TEST-INV-001');
        $this->seedInvoice(ClinicSeeder::SMILE_ID, '10000000000002', '2027-01-05', '10:00', 'SMILE-TEST-INV-002');
        $this->seedInvoice(ClinicSeeder::SHIFA_ID, '10000000000006', '2027-01-06', '09:00', 'SHIFA-TEST-INV-001');
        $this->seedInvoice(ClinicSeeder::SHIFA_ID, '10000000000007', '2027-01-06', '10:00', 'SHIFA-TEST-INV-002');
        $this->seedInvoice(ClinicSeeder::CARE_ID, '10000000000011', '2027-01-07', '09:00', 'CAREPLUS-TEST-INV-001');
        $this->seedInvoice(ClinicSeeder::CARE_ID, '10000000000012', '2027-01-07', '10:00', 'CAREPLUS-TEST-INV-002');
    }

    private function seedInvoice(string $clinicId, string $nationalId, string $date, string $time, string $invoiceNumber): void
    {
        app(TenantContext::class)->setClinicId($clinicId);
        $patient = $this->patient($nationalId, $clinicId);
        $matches = Appointment::query()->where('clinic_id', $clinicId)->where('patient_id', $patient->id)->whereDate('appointment_date', $date)->whereTime('appointment_time', $time)->get();
        if ($matches->count() !== 1) {
            throw new RuntimeException("Expected exactly one completed appointment for invoice {$invoiceNumber}; found {$matches->count()}.");
        }
        $appointment = $matches->first();
        if ($appointment->status !== 'completed' || !$appointment->completed_at) {
            throw new RuntimeException("Invoice {$invoiceNumber} requires a completed appointment with completed_at.");
        }

        $existing = Invoice::query()->where('appointment_id', $appointment->id)->with('items')->first();
        if ($existing) {
            if ((string) $existing->clinic_id !== $clinicId || (string) $existing->patient_id !== (string) $patient->id || $existing->invoice_number !== $invoiceNumber || $existing->items->count() !== 1) {
                throw new RuntimeException("Existing invoice {$existing->id} conflicts with seeded values for {$invoiceNumber}; refusing to modify or reassign it.");
            }
            $item = $existing->items->first();
            if ($item->item_type !== 'consultation' || $item->description !== 'Consultation fee' || (string) $item->amount !== (string) $appointment->consultation_fee || (string) $existing->total_amount !== (string) $appointment->consultation_fee) {
                throw new RuntimeException("Existing invoice {$existing->id} has a conflicting fee or total.");
            }
            return;
        }

        if (Invoice::query()->where('invoice_number', $invoiceNumber)->exists()) {
            throw new RuntimeException("Invoice number {$invoiceNumber} is already assigned to another record; refusing to reuse it.");
        }

        app(\App\Services\Billing\InvoiceService::class)->create($appointment->id, $invoiceNumber);
    }
}
