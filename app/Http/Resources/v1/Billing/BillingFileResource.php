<?php

namespace App\Http\Resources\v1\Billing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Archivo de facturación. "path" es la ruta lógica dentro del namespace billing (nunca absoluta).
 */
class BillingFileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'exists' => $this->when(array_key_exists('exists', $this->resource), fn () => $this->resource['exists']),
            'original_name' => $this->when(isset($this->resource['original_name']), fn () => $this->resource['original_name']),
            'stored_name' => $this->resource['stored_name'],
            'directory' => $this->resource['directory'],
            'path' => $this->resource['path'],
            'size' => $this->resource['size'] ?? null,
            'checksum' => $this->resource['checksum'] ?? null,
            'mime_type' => $this->resource['mime_type'] ?? null,
            'visibility' => 'private',
        ];
    }
}
