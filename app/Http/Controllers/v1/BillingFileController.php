<?php

namespace App\Http\Controllers\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\v1\Billing\BillingDownloadRequest;
use App\Http\Requests\v1\Billing\BillingUploadRequest;
use App\Http\Requests\v1\Billing\BillingVerifyRequest;
use App\Http\Resources\v1\Billing\BillingFileResource;
use App\Services\v1\BillingStorageService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Contrato de archivo de facturación electrónica (uso interno servicio a servicio).
 *  POST /api/v1/billing/files/upload    201 nuevo | 200 mismo contenido ya almacenado | 409 contenido distinto | 422
 *  GET  /api/v1/billing/files/verify    200 {exists, size, checksum} | 422
 *  GET  /api/v1/billing/files/download  200 binario | 404 | 422
 *  Todos: 401 sin token de facturación válido.
 */
class BillingFileController extends Controller
{
    public function __construct(private readonly BillingStorageService $storage) { }

    public function upload(BillingUploadRequest $request): JsonResponse {
        $result = $this->storage->store(
            $request->file('file'),
            $request->metadata(),
            (string) $request->validated('checksum'),
        );

        return response()->json([
            'success' => true,
            'message' => $result['created'] ? 'Archivo almacenado correctamente.' : 'El archivo ya estaba almacenado con el mismo contenido.',
            'data' => (new BillingFileResource($result['file']))->resolve($request),
        ], $result['created'] ? 201 : 200);
    }

    public function verify(BillingVerifyRequest $request): JsonResponse
    {
        $file = $this->storage->verify($request->metadata());

        return response()->json([
            'success' => true,
            'message' => $file['exists'] ? 'Archivo verificado.' : 'El archivo no existe.',
            'data' => (new BillingFileResource($file))->resolve($request),
        ]);
    }

    public function download(BillingDownloadRequest $request): BinaryFileResponse
    {
        return $this->storage->download($request->metadata());
    }
}
