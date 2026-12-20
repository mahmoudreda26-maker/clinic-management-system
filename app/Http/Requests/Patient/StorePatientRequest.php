<?php

namespace App\Http\Requests\Patient;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Schema;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'address' => Schema::hasColumn('patients', 'address')
                ? ['sometimes', 'nullable', 'string', 'max:255']
                : ['prohibited'],
            'phone' => ['required', 'string', 'max:20'],
            'national_id' => [
                'required',
                'string',
                'size:14',
                Rule::unique('patients', 'national_id'),
            ],
            'clinic_id' => ['prohibited'],
        ];
    }
}
