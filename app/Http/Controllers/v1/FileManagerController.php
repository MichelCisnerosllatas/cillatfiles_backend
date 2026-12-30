<?php

namespace App\Http\Controllers\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\v1\FileManager\FolderRequest;
use App\Http\Requests\v1\FileManager\ListDirectoryRequest;
use App\Http\Requests\v1\FileManager\MoveFileRequest;
use App\Http\Resources\v1\File\FileResource;
use App\Services\v1\FileManagerService;
use App\Services\v1\PrivateStorageService;
use App\Services\v1\PublicStorageService;
use Illuminate\Http\JsonResponse;

/**
 * Administración de archivos y carpetas. {visibility} = public | private.
 */
class FileManagerController extends Controller
{
    public function __construct(
        private readonly FileManagerService $fileManager,
        private readonly PublicStorageService $publicStorage,
        private readonly PrivateStorageService $privateStorage,
    ) {}

    /**
     * Listar los archivos de una carpeta.
     */
    public function index(ListDirectoryRequest $request, string $visibility): JsonResponse {
        $files = $this->fileManager->files(
            $visibility,
            $request->validated('directory'),
            $request->boolean('recursive')
        );

        return response()->json([
            'success' => true,
            'data' => FileResource::collection($files),
        ]);
    }

    /**
     * Mover o renombrar un archivo.
     */
    public function move(MoveFileRequest $request, string $visibility): JsonResponse {
        $path = $this->fileManager->moveFile(
            $visibility,
            $request->validated('path'),
            $request->validated('new_path')
        );

        $storage = $visibility === 'public' ? $this->publicStorage : $this->privateStorage;

        return response()->json([
            'success' => true,
            'message' => 'Archivo movido correctamente.',
            'data' => new FileResource($storage->info($path)),
        ]);
    }

    /**
     * Listar las subcarpetas de una carpeta.
     */
    public function folders(ListDirectoryRequest $request, string $visibility): JsonResponse {
        return response()->json([
            'success' => true,
            'data' => $this->fileManager->folders(
                $visibility,
                $request->validated('directory'),
                $request->boolean('recursive')
            ),
        ]);
    }

    /**
     * Crear una carpeta.
     */
    public function createFolder(FolderRequest $request, string $visibility): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => 'Carpeta creada correctamente.',
            'data' => $this->fileManager->createFolder($visibility, $request->validated('path')),
        ], 201);
    }

    /**
     * Mover o renombrar una carpeta.
     */
    public function moveFolder(FolderRequest $request, string $visibility): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => 'Carpeta movida correctamente.',
            'data' => $this->fileManager->moveFolder(
                $visibility,
                $request->validated('path'),
                $request->validated('new_path')
            ),
        ]);
    }

    /**
     * Eliminar una carpeta. Con contenido exige force=1.
     */
    public function deleteFolder(FolderRequest $request, string $visibility): JsonResponse {
        $this->fileManager->deleteFolder(
            $visibility,
            $request->validated('path'),
            $request->boolean('force')
        );

        return response()->json([
            'success' => true,
            'message' => 'Carpeta eliminada correctamente.',
        ]);
    }
}
