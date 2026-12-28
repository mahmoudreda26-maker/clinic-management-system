<?php

namespace App\Http\Requests\Patient;

use Illuminate\Foundation\Http\FormRequest;

class SearchPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'national_id' => [
                'required',
                'string',
                'regex:/^[0-9]{14}$/',
            ],
        ];
    }

    public function validatedData(): array
    {
        return $this->validated();
    }
}