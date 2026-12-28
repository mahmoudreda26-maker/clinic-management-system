<?php

namespace App\Services\Billing;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Consultation;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class InvoiceService
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function getAll()
    {
        $clinicId = $this->tenantContext->clinicId();

        return Invoice::query()
            ->where('clinic_id', $clinicId)
            ->with([
                'clinic:id,name',
                'patient:id,name',
                'appointment:id,clinic_id,patient_id,appointment_date,appointment_time,status',
                'appointment.consultation:id,clinic_id,appointment_id,doctor_id',
                'appointment.consultation.doctor:id,name,specialty,clinic_id',
                'items',
            ])
            ->latest()
            ->paginate(10);
    }

    public function create(string $appointmentId, ?string $invoiceNumber = null): Invoice
    {
        $clinicId = $this->tenantContext->clinicId();

        try {
            return DB::transaction(function () use ($clinicId, $appointmentId, $invoiceNumber): Invoice {
                $clinic = Clinic::query()->whereKey($clinicId)->lockForUpdate()->firstOrFail();
                $appointment = Appointment::query()
                    ->where('clinic_id', $clinic->id)
                    ->lockForUpdate()
                    ->findOrFail($appointmentId);

                if ($appointment->status !== 'completed') {
                    throw new ConflictHttpException('An invoice can only be created for a completed appointment.');
                }

                $patient = Patient::query()
                    ->where('clinic_id', $clinic->id)
                    ->whereKey($appointment->patient_id)
                    ->first();

                $consultation = Consultation::query()
                    ->where('clinic_id', $clinic->id)
                    ->where('appointment_id', $appointment->id)
                    ->where('patient_id', $appointment->patient_id)
                    ->first();

                $doctor = $consultation
                    ? User::query()
                    ->where('clinic_id', $clinic->id)
                    ->where('role', 'doctor')
                    ->whereKey($consultation->doctor_id)
                    ->first()
                    : null;

                if (! $patient || ! $consultation || ! $doctor) {
                    abort(404);
                }

                $amount = (float) $appointment->consultation_fee;
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'appointment_id' => ['The appointment consultation fee must be greater than zero.'],
                    ]);
                }

                if (Invoice::query()->where('appointment_id', $appointment->id)->exists()) {
                    throw new ConflictHttpException('An invoice already exists for this appointment.');
                }

                if ($invoiceNumber !== null && Invoice::query()->where('invoice_number', $invoiceNumber)->exists()) {
                    throw ValidationException::withMessages([
                        'invoice_number' => ['The requested invoice number is already in use.'],
                    ]);
                }

                $invoice = Invoice::query()->create([
                    'clinic_id' => $clinic->id,
                    'invoice_number' => $invoiceNumber ?? $this->nextInvoiceNumber($clinic->id),
                    'appointment_id' => $appointment->id,
                    'patient_id' => $patient->id,
                    'total_amount' => '0.00',
                    'status' => 'draft',
                ]);

                $invoice->items()->create([
                    'item_type' => 'consultation',
                    'description' => 'Consultation fee',
                    'amount' => $appointment->consultation_fee,
                ]);

                $total = (string) $invoice->items()->sum('amount');
                $invoice->update(['total_amount' => $total]);

                return $invoice->load([
                    'clinic' => fn($query) => $query->whereKey($clinic->id),
                    'patient',
                    'appointment',
                    'items',
                ])->setRelation('doctor', $doctor);
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictHttpException('An invoice already exists for this appointment.', $exception);
        } catch (QueryException $exception) {
            if ($this->isInvoiceUniqueViolation($exception)) {
                throw new ConflictHttpException('An invoice already exists for this appointment.', $exception);
            }
            throw $exception;
        }
    }

    private function nextInvoiceNumber(string $clinicId): string
    {
        $prefix = 'INV-' . now()->format('dmy') . '-';
        $existing = Invoice::query()
            ->where('clinic_id', $clinicId)
            ->where('invoice_number', 'like', $prefix . '%')
            ->pluck('invoice_number');

        $last = 0;
        foreach ($existing as $number) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', $number, $matches)) {
                $last = max($last, (int) $matches[1]);
            }
        }

        return $prefix . str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    private function isInvoiceUniqueViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'invoices_appointment_id_unique')
            || str_contains($message, 'unique constraint failed: invoices.appointment_id');
    }
}
