<?php

namespace App\Services\v1;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use RuntimeException;
use Throwable;

/**
 * Archivos PÚBLICOS → storage/app/public
 * Además de la API, se pueden ver directo por URL: APP_URL/storage/...
 */
class PublicStorageService
{
    private FilesystemAdapter $disk;

    public function __construct()
    {
        // Disco 'public' (storage/app/public)
        $this->disk = Storage::disk(
            config('storage.disks.public')
        );
    }

    /**
     * Subir un archivo individual.
     */
    public function upload(UploadedFile $file, string $directory): array {
        $extension = strtolower($file->getClientOriginalExtension());

        $extension = preg_match(
            '/\A[a-z0-9]{1,15}\z/',
            $extension
        ) ? $extension : 'bin';

        $storedName = Str::uuid()->toString(). '.' . $extension;
        $mimeType = $file->getMimeType() ?: 'application/octet-stream';
        $size = $file->getSize();

        $path = $this->disk->putFileAs($directory, $file, $storedName);
        if ($path === false) {
            throw new RuntimeException('No se pudo almacenar el archivo.');
        }

        return [
            'original_name' => $file->getClientOriginalName(),
            'stored_name' => $storedName,
            'directory' => $directory,
            'path' => $path,
            'extension' => $extension,
            'mime_type' => $mimeType,
            'size' => $size,
            'visibility' => 'public',
            'url' => $this->disk->url($path), // URL directa, sin token
        ];
    }

    /**
     * Subir múltiples archivos.
     */
    public function uploadMultiple(array $files, string $directory): array {
        $uploadedFiles = [];

        try {
            foreach ($files as $file) {
                $uploadedFiles[] = $this->upload($file, $directory);
            }

            return $uploadedFiles;

        } catch (Throwable $exception) {

            // Intentar revertir los archivos ya subidos.
            foreach ($uploadedFiles as $uploaded) {
                try {
                    $this->disk->delete($uploaded['path']);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }
    }

    /**
     * Verificar si existe un archivo.
     */
    public function exists(string $path): bool {
        return $this->disk->fileExists($path);
    }

    /**
     * Obtener información de un archivo.
     */
    public function info(string $path): array {
        $this->ensureExists($path);

        return [
            'stored_name' => basename($path),
            'directory' => dirname($path),
            'path' => $path,
            'extension' => pathinfo(
                $path,
                PATHINFO_EXTENSION
            ),
            'mime_type' => $this->disk->mimeType($path),
            'size' => $this->disk->size($path),
            'last_modified' => date(
                'c',
                $this->disk->lastModified($path)
            ),
            'visibility' => 'public',
            'url' => $this->disk->url($path), // URL directa, sin token
        ];
    }

    /**
     * Visualizar un archivo.
     */
    public function preview(string $path): BinaryFileResponse {
        $this->ensureExists($path);
        $mimeType = $this->disk->mimeType($path);

        $allowedMimeTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
            'image/bmp',
            'application/pdf',
            'video/mp4',
            'video/webm',
            'video/quicktime',
            'audio/mpeg',
            'audio/wav',
            'audio/ogg',
            'text/plain',
        ];

        if (!in_array($mimeType, $allowedMimeTypes, true)) {
            abort(
                415,
                'Este formato no admite visualización directa.'
            );
        }

        return response()->file(
            $this->disk->path($path),
            [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=86400',
            ]
        );
    }

    /**
     * Descargar un archivo.
     */
    public function download(string $path): BinaryFileResponse {
        $this->ensureExists($path);
        return response()->download(
            $this->disk->path($path),
            basename($path),
            [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=86400',
            ]
        );
    }

    /**
     * Eliminar un archivo.
     */
    public function delete(string $path): void {
        $this->ensureExists($path);

        if (!$this->disk->delete($path)) {
            throw new RuntimeException('No se pudo eliminar el archivo.');
        }
    }

    /**
     * Verificar que el archivo existe.
     */
    private function ensureExists(string $path): void {
        if (!$this->exists($path)) {
            abort(404, 'El archivo no existe.');
        }
    }
}
