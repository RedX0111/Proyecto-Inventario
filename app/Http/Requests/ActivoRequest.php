<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('codigo_patrimonial')) {
            $limpio = preg_replace('/\s+/u', ' ', trim((string) $this->input('codigo_patrimonial')));
            $this->merge([
                'codigo_patrimonial' => mb_strtoupper($limpio ?? '', 'UTF-8'),
            ]);
        }
    }

    public function rules(): array
    {
        $esCreacion = $this->isMethod('post');

        $reglas = [
            'denominacion' => ['required', 'string', 'max:255'],
            'serie' => ['nullable', 'string', 'max:100'],
            'dimensiones' => ['nullable', 'string', 'max:100'],
            'mar_id' => ['nullable', 'integer'],
            'mod_id' => ['nullable', 'integer'],
            'col_id' => ['nullable', 'integer'],
            'cla_id' => ['nullable', 'integer'],
            'est_id' => ['nullable', 'integer'],
            'ubi_id' => ['nullable', 'integer'],
            'per_id' => ['nullable', 'integer'],
        ];

        if ($esCreacion) {
            $reglas['codigo_patrimonial'] = [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9\/\-]+$/',
                'unique:bd_activos_maestro,act_codigo',
            ];
        }

        return $reglas;
    }
}
