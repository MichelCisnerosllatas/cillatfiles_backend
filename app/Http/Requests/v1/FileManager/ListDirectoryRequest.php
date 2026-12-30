<?php

namespace App\Http\Requests\v1\FileManager;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Listar archivos o carpetas. "directory" es obligatorio: no se lista la raíz, donde están
 * las carpetas de todos los proyectos.
 */
class ListDirectoryRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'directory' => ['required', 'string', 'max:200', 'regex:/\A[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)*\z/'],
            'recursive' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array {
        return [
            'directory.required' => 'Debe indicar un directorio.',
            'directory.regex' => 'El directorio no es válido.',
        ];
    }
}
