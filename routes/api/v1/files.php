<?php

use App\Http\Controllers\v1\PrivateFileController;
use App\Http\Controllers\v1\PublicFileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Archivos PRIVADOS (storage/app/private) - todo con token
|--------------------------------------------------------------------------
| "files" es el prefijo antiguo (compatibilidad): mismas rutas, también a PRIVADO.
*/
foreach (['files/private', 'files'] as $prefix) {
    Route::prefix($prefix)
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
}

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

// Lectura: sin token (limitado a 60 peticiones por minuto por IP; con token válido, sin límite)
Route::prefix('files/public')
    ->middleware('throttle:public-files')
    ->controller(PublicFileController::class)->group(function () {
        Route::get('/exists', 'exists');
        Route::get('/info', 'info');
        Route::get('/preview', 'preview');
        Route::get('/download', 'download');
    });
