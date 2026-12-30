<?php

use Illuminate\Support\Facades\Route;

Route::get('/status', function () {
    return response()->json([
        'success' => true,
        'service' => 'Storage Service',
        'version' => '1.0.0',
        'status' => 'running',
    ]);
});

// Se usa require (no require_once): los tests recargan las rutas en cada caso.
require __DIR__.'/files.php';
require __DIR__.'/billing.php';
require __DIR__.'/file_manager.php';
