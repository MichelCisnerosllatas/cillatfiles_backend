<?php

namespace App\Services\v1;

use App\Exceptions\BillingStorageException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Archivo permanente de comprobantes electrónicos con nombres deterministas.
 *
 * Ruta lógica (la construye el servidor con metadatos validados; nunca con rutas del cliente):
 *   billing/{ruc}/{sistema}/{entorno_sunat}/{YYYY}/{MM}/{DD}/{tipo}/{identificador}/{categoria}/{archivo}
 * Disco: "billing" (storage/app/public/billing). Se abre sin token en APP_URL/storage/{ruta lógica}.
 * Los demás endpoints no pueden escribir, mover ni borrar en esa carpeta.
 *
 * Garantías: escritura en archivo temporal del mismo directorio + publicación sin sobrescritura,
 * bajo bloqueo por destino. Mismo destino y mismo hash => 200; distinto hash => 409 sin modificar nada.
 */
class BillingStorageService
{
    public const ROOT = 'billing';

    public const SYSTEM_PATTERN = '/\A[a-z0-9](?:[a-z0-9_-]{0,78}[a-z0-9])?\z/';

    public const METADATA_KEYS = ['ruc', 'sistema', 'entorno_sunat', 'fecha_emision', 'tipo_comprobante', 'identificador', 'tipo_archivo'];

    public const TYPE_NAMES = [
        '01' => 'facturas',
        '03' => 'boletas',
        '07' => 'notas_credito',
        '08' => 'notas_debito',
        '09' => 'guias_remision',
        '31' => 'guias_remision_transportista',
        '20' => 'retenciones',
        '40' => 'percepciones',
        'RC' => 'resumenes_diarios',
        'RA' => 'comunicaciones_baja',
    ];

    /** tipo_archivo => [categoría, extensión, firma de bytes, mime] */
    public const FILE_GROUPS = [
        'xml' => ['xml', 'xml', '<', 'application/xml'],
        'zip' => ['zip', 'zip', "PK\x03\x04", 'application/zip'],
        'cdr_zip' => ['cdr', 'zip', "PK\x03\x04", 'application/zip'],
        'cdr_xml' => ['cdr', 'xml', '<', 'application/xml'],
        'qr' => ['qr', 'png', "\x89PNG", 'image/png'],
        'pdf_a4' => ['pdf', 'pdf', '%PDF-', 'application/pdf'],
        'pdf_ticket_80' => ['pdf', 'pdf', '%PDF-', 'application/pdf'],
        'pdf_ticket_58' => ['pdf', 'pdf', '%PDF-', 'application/pdf'],
    ];

    private const MAX_DIRECTORY_LENGTH = 200;

    /**
     * @param array<string, string> $metadata
     * @return array{created: bool, file: array<string, mixed>}
     */
    public function store(UploadedFile $file, array $metadata, string $checksum): array
    {
        $location = $this->location($metadata);

        if ($file->getClientOriginalName() !== $location['file_name']) {
            throw new BillingStorageException('El nombre del archivo no coincide con el nombre esperado.', 422, [
                'file' => ["Se esperaba {$location['file_name']}."],
            ]);
        }

        $source = $file->getRealPath();
        if ($source === false || ! is_file($source)) {
            throw new BillingStorageException('El archivo recibido no es válido.', 422);
        }

        $this->assertContent($source, $metadata['tipo_archivo']);

        if (! hash_equals($checksum, (string) hash_file('sha256', $source))) {
            throw new BillingStorageException('El checksum no coincide con el contenido recibido.', 422, [
                'checksum' => ['El SHA-256 del archivo no coincide.'],
            ]);
        }

        $lock = Cache::store(config('storage.billing.lock_store'))->lock(
            'billing-file:'.hash('sha256', $location['relative_path']),
            (int) config('storage.billing.lock_seconds', 30),
        );

        try {
            $acquired = $lock->block((int) config('storage.billing.lock_wait_seconds', 10));
        } catch (Throwable) {
            $acquired = false;
        }

        if (! $acquired) {
            throw new BillingStorageException('El destino está siendo escrito por otra petición. Reintente.', 503);
        }

        try {
            $directory = $this->ensureDirectory($location['relative_directory']);
            $target = $directory.DIRECTORY_SEPARATOR.$location['file_name'];

            if (is_link($target)) {
                throw new BillingStorageException('Destino no permitido.', 409);
            }

            if (is_file($target)) {
                if (hash_equals($checksum, (string) hash_file('sha256', $target))) {
                    return ['created' => false, 'file' => $this->describe($location, $target, $metadata['tipo_archivo'], $file->getClientOriginalName())];
                }

                throw new BillingStorageException('Ya existe un archivo distinto en el destino; no se sobrescribe.', 409);
            }

            $this->publish($source, $directory, $target, $checksum);

            return ['created' => true, 'file' => $this->describe($location, $target, $metadata['tipo_archivo'], $file->getClientOriginalName())];
        } finally {
            $lock->release();
        }
    }

    /**
     * Existencia, tamaño y SHA-256 calculado sobre los bytes reales.
     *
     * @param array<string, string> $metadata
     * @return array<string, mixed>
     */
    public function verify(array $metadata): array
    {
        $location = $this->location($metadata);
        $target = $this->existingTarget($location);

        if ($target === null) {
            return [
                'exists' => false,
                'stored_name' => $location['file_name'],
                'directory' => $location['directory'],
                'path' => $location['path'],
            ];
        }

        return ['exists' => true] + $this->describe($location, $target, $metadata['tipo_archivo']);
    }

    /**
     * Descarga binaria interna, restringida al namespace billing.
     *
     * @param array<string, string> $metadata
     */
    public function download(array $metadata): BinaryFileResponse
    {
        $location = $this->location($metadata);
        $target = $this->existingTarget($location);

        if ($target === null) {
            throw new BillingStorageException('El archivo no existe.', 404);
        }

        return response()->download($target, $location['file_name'], [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-Checksum-Sha256' => (string) hash_file('sha256', $target),
        ]);
    }

    /**
     * Construye nombre y ruta desde metadatos validados contra catálogo.
     *
     * @param array<string, string> $metadata
     * @return array{file_name: string, relative_directory: string, relative_path: string, directory: string, path: string}
     */
    public function location(array $metadata): array
    {
        foreach (self::METADATA_KEYS as $key) {
            if (! isset($metadata[$key]) || $metadata[$key] === '') {
                throw new BillingStorageException('Metadatos incompletos.', 422, [$key => ['Campo obligatorio.']]);
            }
        }

        $ruc = $metadata['ruc'];
        $system = $metadata['sistema'];
        $environment = $metadata['entorno_sunat'];
        $type = $metadata['tipo_comprobante'];
        $identifier = $metadata['identificador'];
        $fileType = $metadata['tipo_archivo'];

        if (preg_match('/\A\d{11}\z/', $ruc) !== 1
            || preg_match(self::SYSTEM_PATTERN, $system) !== 1
            || ! in_array($environment, ['beta', 'produccion'], true)
            || ! isset(self::TYPE_NAMES[$type])
            || ! isset(self::FILE_GROUPS[$fileType])) {
            throw new BillingStorageException('Metadatos inválidos.', 422);
        }

        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $metadata['fecha_emision'], $date) !== 1
            || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            throw new BillingStorageException('Fecha de emisión inválida.', 422, ['fecha_emision' => ['Fecha inválida.']]);
        }

        $isSummary = in_array($type, ['RC', 'RA'], true);
        $identifierPattern = $isSummary ? '/\A'.$type.'-\d{8}-\d{1,5}\z/' : '/\A[A-Z0-9]{4}-\d{1,8}\z/';
        if (preg_match($identifierPattern, $identifier) !== 1) {
            throw new BillingStorageException('El identificador no corresponde al tipo de comprobante.', 422, ['identificador' => ['Identificador inválido.']]);
        }

        [$group, $extension] = self::FILE_GROUPS[$fileType];
        $base = $isSummary ? "{$ruc}-{$identifier}" : "{$ruc}-{$type}-{$identifier}";

        $fileName = match ($fileType) {
            'xml', 'zip' => "{$base}.{$extension}",
            'cdr_zip', 'cdr_xml' => "R-{$base}.{$extension}",
            'qr' => "{$base}-QR.png",
            'pdf_a4' => "{$base}-A4.pdf",
            'pdf_ticket_80' => "{$base}-TICKET80.pdf",
            'pdf_ticket_58' => "{$base}-TICKET58.pdf",
        };

        $relativeDirectory = implode('/', [
            $ruc, $system, $environment, $date[1], $date[2], $date[3], self::TYPE_NAMES[$type], $identifier, $group,
        ]);
        $directory = self::ROOT.'/'.$relativeDirectory;

        if (strlen($directory) > self::MAX_DIRECTORY_LENGTH) {
            throw new BillingStorageException('La ruta excede la longitud permitida.', 422);
        }

        return [
            'file_name' => $fileName,
            'relative_directory' => $relativeDirectory,
            'relative_path' => $relativeDirectory.'/'.$fileName,
            'directory' => $directory,
            'path' => $directory.'/'.$fileName,
        ];
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('storage.billing.disk', 'billing'));
    }

    private function rootPath(): string
    {
        $root = realpath($this->disk()->path(''));
        if ($root === false) {
            $this->disk()->makeDirectory('');
            $root = realpath($this->disk()->path(''));
        }

        if ($root === false) {
            throw new BillingStorageException('Almacenamiento de facturación no disponible.', 503);
        }

        return $root;
    }

    /**
     * Crea el directorio bajo demanda y comprueba que ningún segmento sea un enlace simbólico
     * y que la ruta real permanezca dentro de la raíz del disco.
     */
    private function ensureDirectory(string $relativeDirectory): string
    {
        $root = $this->rootPath();
        $current = $root;

        foreach (explode('/', $relativeDirectory) as $segment) {
            $current .= DIRECTORY_SEPARATOR.$segment;

            if (is_link($current)) {
                throw new BillingStorageException('Destino no permitido.', 409);
            }

            if (! is_dir($current) && ! @mkdir($current, 0755) && ! is_dir($current)) {
                throw new BillingStorageException('No se pudo crear el directorio de destino.', 503);
            }
        }

        $real = realpath($current);
        if ($real === false || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            throw new BillingStorageException('Destino no permitido.', 409);
        }

        return $real;
    }

    /**
     * @param array{relative_directory: string, file_name: string} $location
     */
    private function existingTarget(array $location): ?string
    {
        $root = $this->rootPath();
        $target = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $location['relative_directory']).DIRECTORY_SEPARATOR.$location['file_name'];

        if (is_link($target) || ! is_file($target)) {
            return null;
        }

        $real = realpath($target);
        if ($real === false || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    /**
     * Copia a un temporal del mismo directorio, verifica el hash y publica sin sobrescribir.
     */
    private function publish(string $source, string $directory, string $target, string $checksum): void
    {
        $temporary = $directory.DIRECTORY_SEPARATOR.'.upload-'.bin2hex(random_bytes(8)).'.tmp';

        try {
            if (! @copy($source, $temporary)) {
                throw new BillingStorageException('No se pudo escribir el archivo.', 503);
            }

            if (! hash_equals($checksum, (string) hash_file('sha256', $temporary))) {
                throw new BillingStorageException('El archivo se alteró durante la escritura.', 503);
            }

            // link() publica de forma atómica y falla si el destino existe (sin sobrescritura).
            if (@link($temporary, $target)) {
                return;
            }

            if (file_exists($target)) {
                throw new BillingStorageException('Ya existe un archivo distinto en el destino; no se sobrescribe.', 409);
            }

            // Sistemas sin hard links: rename bajo el bloqueo del destino ya verificado como inexistente.
            if (! @rename($temporary, $target)) {
                throw new BillingStorageException('No se pudo publicar el archivo.', 503);
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * @param array{directory: string, path: string, file_name: string} $location
     * @return array<string, mixed>
     */
    private function describe(array $location, string $target, string $fileType, ?string $originalName = null): array
    {
        return array_filter([
            'original_name' => $originalName,
            'stored_name' => $location['file_name'],
            'directory' => $location['directory'],
            'path' => $location['path'],
            'size' => filesize($target),
            'checksum' => (string) hash_file('sha256', $target),
            'mime_type' => self::FILE_GROUPS[$fileType][3],
            'visibility' => 'public',
        ], fn ($value) => $value !== null);
    }

    private function assertContent(string $source, string $fileType): void
    {
        [, , $signature] = self::FILE_GROUPS[$fileType];

        $handle = fopen($source, 'rb');
        $head = $handle === false ? '' : (string) fread($handle, 512);
        if ($handle !== false) {
            fclose($handle);
        }

        $head = ltrim($head, "\xEF\xBB\xBF \t\r\n");
        if ($head === '' || ! str_starts_with($head, $signature)) {
            throw new BillingStorageException('El contenido no corresponde al tipo de archivo declarado.', 422, [
                'file' => ['Contenido incompatible con tipo_archivo.'],
            ]);
        }
    }
}
