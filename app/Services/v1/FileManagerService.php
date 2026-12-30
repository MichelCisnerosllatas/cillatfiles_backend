<?php

namespace App\Services\v1;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\StorageAttributes;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;
use RuntimeException;

/**
 * Administra lo ya guardado en storage/app/public y storage/app/private: listar, mover,
 * renombrar y manejar carpetas. Subir, ver y eliminar archivos está en PublicStorageService
 * y PrivateStorageService.
 *
 * La carpeta "billing" queda bloqueada en ambos discos (PrivateStorageService::assertNotReserved).
 */
class FileManagerService
{
    /**
     * Archivos de una carpeta.
     */
    public function files(string $visibility, string $directory, bool $recursive): array {
        $disk = $this->disk($visibility);

        // Por extensión: al listar no se abre cada archivo para detectar su tipo.
        $mimeTypes = new ExtensionMimeTypeDetector;

        return collect($this->contents($visibility, $directory, $recursive))
            ->filter(fn (StorageAttributes $item) => $this->isVisibleFile($item))
            ->map(function (StorageAttributes $item) use ($visibility, $disk, $mimeTypes) {
                $path = $item->path();
                $lastModified = $item->lastModified();

                $file = [
                    'stored_name' => basename($path),
                    'directory' => dirname($path),
                    'path' => $path,
                    'extension' => pathinfo($path, PATHINFO_EXTENSION),
                    'mime_type' => $mimeTypes->detectMimeTypeFromPath($path) ?? 'application/octet-stream',
                    'size' => $item->fileSize(),
                    'last_modified' => $lastModified === null ? null : date('c', $lastModified),
                    'visibility' => $visibility,
                ];

                return $visibility === 'public' ? $file + ['url' => $disk->url($path)] : $file;
            })
            ->sortBy('path')
            ->values()
            ->all();
    }

    /**
     * Mover o renombrar un archivo. Devuelve la ruta nueva.
     */
    public function moveFile(string $visibility, string $path, string $newPath): string {
        $this->assertAllowed($path);
        $disk = $this->disk($visibility);

        abort_unless($disk->fileExists($path), 404, 'El archivo no existe.');

        if ($visibility === 'public') {
            PublicStorageService::assertAllowedExtension(pathinfo($newPath, PATHINFO_EXTENSION), 'new_path');
        }

        $this->ensureFree($visibility, $newPath);

        if (! $disk->move($path, $newPath)) {
            throw new RuntimeException('No se pudo mover el archivo.');
        }

        return $newPath;
    }

    /**
     * Subcarpetas de una carpeta.
     */
    public function folders(string $visibility, string $directory, bool $recursive): array {
        return collect($this->contents($visibility, $directory, $recursive))
            ->filter(fn (StorageAttributes $item) => $item->isDir())
            ->map(fn (StorageAttributes $item) => $this->folderInfo($visibility, $item->path()))
            ->sortBy('path')
            ->values()
            ->all();
    }

    public function createFolder(string $visibility, string $path): array {
        $this->ensureFree($visibility, $path);

        if (! $this->disk($visibility)->makeDirectory($path)) {
            throw new RuntimeException('No se pudo crear la carpeta.');
        }

        return $this->folderInfo($visibility, $path);
    }

    public function moveFolder(string $visibility, string $path, string $newPath): array {
        $this->ensureFolder($visibility, $path);

        if (str_starts_with($newPath.'/', $path.'/')) {
            throw ValidationException::withMessages([
                'new_path' => 'No se puede mover una carpeta dentro de sí misma.',
            ]);
        }

        $this->ensureFree($visibility, $newPath);

        $disk = $this->disk($visibility);
        $destination = $disk->path($newPath);
        File::ensureDirectoryExists(dirname($destination));

        if (! File::moveDirectory($disk->path($path), $destination)) {
            throw new RuntimeException('No se pudo mover la carpeta.');
        }

        return $this->folderInfo($visibility, $newPath);
    }

    public function deleteFolder(string $visibility, string $path, bool $force): void {
        // La carpeta principal de un proyecto no se borra por la API: arrastraría todo lo suyo.
        abort_unless(str_contains($path, '/'), 403, 'La carpeta principal de un proyecto no se puede eliminar.');

        if ($this->contents($visibility, $path, false) !== [] && ! $force) {
            abort(409, 'La carpeta no está vacía.');
        }

        if (! $this->disk($visibility)->deleteDirectory($path)) {
            throw new RuntimeException('No se pudo eliminar la carpeta.');
        }
    }

    private function disk(string $visibility): FilesystemAdapter {
        return Storage::disk(config("storage.disks.{$visibility}"));
    }

    private function contents(string $visibility, string $directory, bool $recursive): array {
        $this->ensureFolder($visibility, $directory);

        return $this->disk($visibility)->getDriver()->listContents($directory, $recursive)->toArray();
    }

    private function folderInfo(string $visibility, string $path): array {
        $children = collect($this->contents($visibility, $path, false));
        $lastModified = @filemtime($this->disk($visibility)->path($path));

        return [
            'name' => basename($path),
            'path' => $path,
            'parent' => str_contains($path, '/') ? Str::beforeLast($path, '/') : null,
            'files_count' => $children->filter(fn (StorageAttributes $item) => $this->isVisibleFile($item))->count(),
            'folders_count' => $children->filter(fn (StorageAttributes $item) => $item->isDir())->count(),
            'last_modified' => $lastModified === false ? null : date('c', $lastModified),
        ];
    }

    private function isVisibleFile(StorageAttributes $item): bool {
        return $item->isFile() && ! str_starts_with(basename($item->path()), '.');
    }

    private function ensureFolder(string $visibility, string $path): void {
        $this->assertAllowed($path);

        abort_unless($this->disk($visibility)->directoryExists($path), 404, 'La carpeta no existe.');
    }

    private function ensureFree(string $visibility, string $path): void {
        $this->assertAllowed($path);
        $disk = $this->disk($visibility);

        abort_if(
            $disk->fileExists($path) || $disk->directoryExists($path),
            409,
            'Ya existe un archivo o una carpeta en esa ruta.'
        );
    }

    private function assertAllowed(string $path): void {
        PrivateStorageService::assertNotReserved($path);
    }
}
