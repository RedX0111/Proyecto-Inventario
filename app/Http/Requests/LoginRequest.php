<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $credencial = $this->input('usu_dni') ?? $this->input('credencial') ?? $this->input('email');
        if ($credencial !== null) {
            $this->merge([
                'usu_dni' => trim((string) $credencial),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'usu_dni' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'usu_dni.required' => 'Ingresa tu DNI o correo electrónico institucional.',
            'password.required' => 'Ingresa tu contraseña.',
        ];
    }
}
