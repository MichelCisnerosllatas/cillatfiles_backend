<?php

namespace App\Http\Requests\v1\File;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class FilePatchRequest extends FormRequest
{
    /**
     * Este Request será reutilizado para visualizar, descargar, consultar y eliminar archivos.
     */
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'path' => [
                'required',
                'string',
                'max:500',
                'regex:/\A(?:[a-zA-Z0-9_-]+\/)+[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9]+)?\z/',
            ],

        ];
    }

    public function messages(): array {
        return [
            'path.required' => 'Debe indicar la ruta del archivo.',
            'path.regex' => 'La ruta del archivo no es válida.',
        ];
    }
}
