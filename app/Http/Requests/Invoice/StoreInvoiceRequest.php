<?php

namespace App\Http\Requests\Invoice;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['owner', 'receptionist'], true)
            && (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return ['appointment_id' => ['required', 'uuid']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $unexpected = array_diff(array_keys($this->all()), ['appointment_id']);
            foreach ($unexpected as $key) {
                $validator->errors()->add((string) $key, 'Only appointment_id may be provided.');
            }
        });
    }
}
