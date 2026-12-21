<?php

use App\Http\Controllers\v1\BillingFileController;
use App\Http\Controllers\v1\PrivateFileController;
use App\Http\Controllers\v1\PublicFileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::get('/status', function () {
        return response()->json([
            'success' => true,
            'service' => 'Storage Service',
            'version' => '1.0.0',
            'status' => 'running',
        ]);
    });

    /*
    |--------------------------------------------------------------------------
    | Archivos PRIVADOS (storage/app/private) - todo con token
    |--------------------------------------------------------------------------
    */
    Route::prefix('files/private')
        ->middleware('storage.auth')
        ->controller(PrivateFileController::class)->group(function () {
            Route::post('/upload', 'upload');
            Route::post('/upload-multiple', 'uploadMultiple');
            Route::get('/exists', 'exists');
            Route::get('/info', 'info');
            Route::get('/preview', 'preview');
            Route::get('/download', 'download');
            Route::delete('/', 'destroy');
        });

    /*
    |--------------------------------------------------------------------------
    | Archivos PÚBLICOS (storage/app/public)
    |--------------------------------------------------------------------------
    */

    // Escritura: con token
    Route::prefix('files/public')
        ->middleware('storage.auth')
        ->controller(PublicFileController::class)->group(function () {
            Route::post('/upload', 'upload');
            Route::post('/upload-multiple', 'uploadMultiple');
            Route::delete('/', 'destroy');
        });

    // Lectura: sin token (limitado a 60 peticiones por minuto por IP)
    Route::prefix('files/public')
        ->middleware('throttle:60,1')
        ->controller(PublicFileController::class)->group(function () {
            Route::get('/exists', 'exists');
            Route::get('/info', 'info');
            Route::get('/preview', 'preview');
            Route::get('/download', 'download');
        });

    /*
    |--------------------------------------------------------------------------
    | Facturación electrónica (disco "billing", mismo token STORAGE_API_KEY)
    |--------------------------------------------------------------------------
    | Nombres deterministas y rutas construidas por el servidor. Grupo independiente:
    | no amplía el acceso de los consumidores existentes.
    */
    Route::prefix('billing/files')
        ->middleware('storage.auth')
        ->controller(BillingFileController::class)->group(function () {
            Route::post('/upload', 'upload');
            Route::get('/verify', 'verify');
            Route::get('/download', 'download');
        });

    /*
    |--------------------------------------------------------------------------
    | Rutas antiguas (compatibilidad) - apuntan a PRIVADO, con token
    |--------------------------------------------------------------------------
    */
    Route::prefix('files')
        ->middleware('storage.auth')
        ->controller(PrivateFileController::class)->group(function () {
            Route::post('/upload', 'upload');
            Route::post('/upload-multiple', 'uploadMultiple');
            Route::get('/exists', 'exists');
            Route::get('/info', 'info');
            Route::get('/preview', 'preview');
            Route::get('/download', 'download');
            Route::delete('/', 'destroy');
        });
});
