<?php

namespace App\Http\Requests\v1\File;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadFileRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [

            'file' => [
                'required',
                'file',
                'max:' . config('storage.max_file_size'),
            ],

            'directory' => [
                'required',
                'string',
                'max:200',
                'regex:/\A[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)*\z/',

                //Por ejemplo, se permitirán directorios como:
                //productos
                //productos/125
                //clientes/documentos
                //proyectos/2026/noviembre
                //carpinteria/contratos
            ],

        ];
    }

    public function messages(): array {
        return [
            'file.required' => 'Debe enviar un archivo.',
            'file.file' => 'El archivo no es válido.',
            'file.max' => 'El archivo supera el tamaño permitido.',
            'directory.required' => 'Debe indicar un directorio.',
            'directory.regex' => 'El directorio no es válido.',
        ];
    }
}
