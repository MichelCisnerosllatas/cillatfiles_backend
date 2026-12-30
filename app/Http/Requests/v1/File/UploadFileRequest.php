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

            // Opcional: nombre final con extensión (silla-1.jpg). Sin esto se usa un UUID.
            'name' => [
                'nullable',
                'string',
                'max:150',
                'regex:/\A[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9]+)?\z/',
            ],

            // Opcional: reemplazar si ya existe un archivo con ese "name".
            'overwrite' => ['nullable', 'boolean'],

        ];
    }

    public function messages(): array {
        return [
            'file.required' => 'Debe enviar un archivo.',
            'file.file' => 'El archivo no es válido.',
            'file.max' => 'El archivo supera el tamaño permitido.',
            'directory.required' => 'Debe indicar un directorio.',
            'directory.regex' => 'El directorio no es válido.',
            'name.regex' => 'El nombre solo admite letras, números, guiones y una extensión.',
        ];
    }
}
