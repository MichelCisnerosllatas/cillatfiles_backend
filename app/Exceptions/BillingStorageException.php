<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Error controlado del contrato de facturación. Se renderiza a sí misma con el formato
 * success/message/errors; no afecta el manejo de errores de los endpoints existentes.
 */
class BillingStorageException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 422, private readonly array $errors = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'errors' => (object) $this->errors,
        ], $this->status);
    }

    public function report(): bool
    {
        // Errores esperados del contrato (conflicto, validación): no se reportan.
        return true;
    }
}
