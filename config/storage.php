<?php


return [

    'api_key' => env('STORAGE_API_KEY'),

    'disks' => [
        'private' => env('STORAGE_PRIVATE_DISK', 'local'),
        'public' => env('STORAGE_PUBLIC_DISK', 'public'),
    ],

    'max_file_size' => (int)env(
        'STORAGE_MAX_FILE_SIZE',
        51200
    ),

    'max_files' => (int)env(
        'STORAGE_MAX_FILES',
        10
    ),

    // No se aceptan en PÚBLICO: el servidor podría ejecutarlos o el navegador abrirlos como página.
    'public_blocked_extensions' => [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phtml', 'phps', 'phar', 'inc',
        'cgi', 'fcgi', 'pl', 'py', 'rb', 'sh', 'asp', 'aspx', 'jsp', 'jspx', 'cfm',
        'html', 'htm', 'xhtml', 'shtml',
    ],

    /*
    |--------------------------------------------------------------------------
    | Archivo de facturación electrónica (contrato /api/v1/billing/files)
    |--------------------------------------------------------------------------
    | Disco propio "billing". Usa el mismo token de los demás endpoints (STORAGE_API_KEY).
    */
    'billing' => [
        'disk' => env('STORAGE_BILLING_DISK', 'billing'),
        // Tamaño máximo por archivo en KB.
        'max_file_size' => (int) env('STORAGE_BILLING_MAX_FILE_SIZE', 10240),
        // Store de caché para bloqueos por destino (vacío = store por defecto).
        // Con varias instancias debe ser un store compartido (redis/database).
        'lock_store' => env('STORAGE_BILLING_LOCK_STORE') ?: null,
        'lock_seconds' => (int) env('STORAGE_BILLING_LOCK_SECONDS', 30),
        'lock_wait_seconds' => (int) env('STORAGE_BILLING_LOCK_WAIT', 10),
    ],

];
