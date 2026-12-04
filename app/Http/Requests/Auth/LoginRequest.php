<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = $this->input('phone');
        if (! is_string($input) && ! is_int($input)) {
            return;
        }

        $phone = preg_replace('/\D+/', '', (string) $input);
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
            $phone = substr($phone, 2);
        }
        $this->merge(['phone' => $phone]);
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:15'],
            'password' => ['required', 'string'],
        ];
    }
}
