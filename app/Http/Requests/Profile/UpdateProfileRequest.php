<?php

namespace App\Http\Requests\Profile;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->user()?->getKey()),
            ],
            'password' => ['sometimes', 'required', 'string', Password::min(8)->mixedCase()->numbers()->symbols()],
            'national_id' => [
                'sometimes', 'nullable', 'string', 'regex:/^[0-9]{14}$/',
                Rule::unique('users', 'national_id')->ignore($this->user()?->getKey()),
            ],
            'role' => ['prohibited'],
            'clinic_id' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }
}
