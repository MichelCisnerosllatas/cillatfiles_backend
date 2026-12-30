<?php

namespace App\Http\Controllers\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Http\Requests\v1\File\UploadFileRequest;
use App\Http\Requests\v1\File\UploadMultipleFileRequest;
use App\Http\Requests\v1\File\FilePatchRequest;
use App\Http\Resources\v1\File\FileResource;
use App\Services\v1\PublicStorageService;

/**
 * Archivos PÚBLICOS → storage/app/public
 */
class PublicFileController extends Controller
{
    public function __construct(
        private readonly PublicStorageService $storageService
    ) {}

    /**
     * Subir un archivo.
     */
    public function upload(UploadFileRequest $request): JsonResponse {

        $file = $this->storageService->upload(
            $request->file('file'),
            $request->validated('directory'),
            $request->validated('name'),
            $request->boolean('overwrite')
        );

        return response()->json([
            'success' => true,
            'message' => 'Archivo almacenado correctamente.',
            'data' => new FileResource($file),
        ], 201);
    }

    /**
     * Subir múltiples archivos.
     */
    public function uploadMultiple(UploadMultipleFileRequest $request): JsonResponse {

        $files = $this->storageService->uploadMultiple(
            $request->file('files'),
            $request->validated('directory')
        );

        return response()->json([
            'success' => true,
            'message' => 'Archivos almacenados correctamente.',
            'data' => FileResource::collection($files),
        ], 201);
    }

    /**
     * Verificar existencia.
     */
    public function exists(FilePatchRequest $request): JsonResponse {

        $exists = $this->storageService->exists(
            $request->validated('path')
        );

        return response()->json([
            'success' => true,
            'data' => [
                'exists' => $exists,
            ],
        ]);
    }

    /**
     * Información del archivo.
     */
    public function info(FilePatchRequest $request): JsonResponse {

        $file = $this->storageService->info(
            $request->validated('path')
        );

        return response()->json([
            'success' => true,
            'data' => new FileResource($file),
        ]);
    }

    /**
     * Visualizar archivo.
     */
    public function preview(FilePatchRequest $request): BinaryFileResponse {

        return $this->storageService->preview(
            $request->validated('path')
        );
    }

    /**
     * Descargar archivo.
     */
    public function download(FilePatchRequest $request): BinaryFileResponse {

        return $this->storageService->download(
            $request->validated('path')
        );
    }

    /**
     * Eliminar archivo.
     */
    public function destroy(FilePatchRequest $request): JsonResponse {

        $this->storageService->delete(
            $request->validated('path')
        );

        return response()->json([
            'success' => true,
            'message' => 'Archivo eliminado correctamente.',
        ]);
    }
}
