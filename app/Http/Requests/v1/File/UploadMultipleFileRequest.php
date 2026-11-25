<?php

namespace App\Http\Requests\v1\File;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadMultipleFileRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [

            'files' => [
                'required',
                'array',
                'min:1',
                'max:' . config('storage.max_files'),
            ],

            'files.*' => [
                'required',
                'file',
                'max:' . config('storage.max_file_size'),
            ],

            'directory' => [
                'required',
                'string',
                'max:200',
                'regex:/\A[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)*\z/',
            ],

        ];
    }

    public function messages(): array
    {
        return array(
            'files.required' => 'Debe enviar archivos.',
            'files.array' => 'Debe enviar un arreglo de archivos.',
            'files.max' => 'Superó la cantidad de archivos permitidos.',
            'files.*.file' => 'Uno de los archivos no es válido.',
            'files.*.max' => 'Uno de los archivos supera el tamaño permitido.',
            'directory.required' => 'Debe indicar un directorio.',
            'directory.regex' => 'El directorio no es válido.',
        );
    }
}
