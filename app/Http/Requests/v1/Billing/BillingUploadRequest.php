<?php

namespace App\Http\Requests\v1\Billing;

class BillingUploadRequest extends BillingFileRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'file' => ['required', 'file', 'max:'.(int) config('storage.billing.max_file_size', 10240)],
            'checksum' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'file.required' => 'Debe enviar un archivo.',
            'file.max' => 'El archivo supera el tamaño permitido.',
            'checksum.regex' => 'El checksum debe ser SHA-256 hexadecimal en minúsculas.',
        ];
    }
}
