<?php

namespace App\Http\Requests\v1\Billing;

use App\Services\v1\BillingStorageService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Metadatos que identifican un archivo de facturación. La ruta la construye el servidor:
 * no se acepta ninguna ruta del cliente.
 */
abstract class BillingFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ruc' => ['required', 'string', 'regex:/\A\d{11}\z/'],
            'sistema' => ['required', 'string', 'max:80', 'regex:'.BillingStorageService::SYSTEM_PATTERN],
            'entorno_sunat' => ['required', 'string', Rule::in(['beta', 'produccion'])],
            'fecha_emision' => ['required', 'date_format:Y-m-d'],
            'tipo_comprobante' => ['required', 'string', Rule::in(array_keys(BillingStorageService::TYPE_NAMES))],
            'identificador' => ['required', 'string', 'max:20', 'regex:/\A(?:[A-Z0-9]{4}-\d{1,8}|R[AC]-\d{8}-\d{1,5})\z/'],
            'tipo_archivo' => ['required', 'string', Rule::in(array_keys(BillingStorageService::FILE_GROUPS))],
        ];
    }

    public function messages(): array
    {
        return [
            'ruc.regex' => 'El RUC debe tener 11 dígitos.',
            'sistema.regex' => 'El código de sistema no es válido.',
            'identificador.regex' => 'El identificador del comprobante no es válido.',
            'tipo_comprobante.in' => 'Tipo de comprobante no catalogado.',
            'tipo_archivo.in' => 'Tipo de archivo no catalogado.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function metadata(): array
    {
        return array_map('strval', $this->safe()->only(BillingStorageService::METADATA_KEYS));
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Datos inválidos.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
