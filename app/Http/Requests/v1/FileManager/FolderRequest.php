<?php

namespace App\Http\Requests\v1\FileManager;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Crear, mover y eliminar carpetas.
 */
class FolderRequest extends FormRequest
{
    private const FOLDER_PATTERN = '/\A[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)*\z/';

    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'path' => ['required', 'string', 'max:200', 'regex:'.self::FOLDER_PATTERN],
            // Solo al mover
            'new_path' => [$this->isMethod('PATCH') ? 'required' : 'exclude', 'string', 'max:200', 'regex:'.self::FOLDER_PATTERN],
            // Solo al eliminar: borra también el contenido
            'force' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array {
        return [
            'path.required' => 'Debe indicar la carpeta.',
            'path.regex' => 'La carpeta no es válida.',
            'new_path.required' => 'Debe indicar la carpeta nueva.',
            'new_path.regex' => 'La carpeta nueva no es válida.',
        ];
    }
}
