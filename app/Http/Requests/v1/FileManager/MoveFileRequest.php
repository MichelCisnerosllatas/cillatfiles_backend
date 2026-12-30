<?php

namespace App\Http\Requests\v1\FileManager;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mover o renombrar un archivo. Mismo formato de ruta que FilePatchRequest.
 */
class MoveFileRequest extends FormRequest
{
    private const PATH_PATTERN = '/\A(?:[a-zA-Z0-9_-]+\/)+[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9]+)?\z/';

    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'path' => ['required', 'string', 'max:500', 'regex:'.self::PATH_PATTERN],
            'new_path' => ['required', 'string', 'max:500', 'regex:'.self::PATH_PATTERN],
        ];
    }

    public function messages(): array {
        return [
            'path.required' => 'Debe indicar la ruta del archivo.',
            'path.regex' => 'La ruta del archivo no es válida.',
            'new_path.required' => 'Debe indicar la ruta nueva.',
            'new_path.regex' => 'La ruta nueva no es válida.',
        ];
    }
}
