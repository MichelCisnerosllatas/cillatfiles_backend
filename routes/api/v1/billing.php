<?php

use App\Http\Controllers\v1\BillingFileController;
use Illuminate\Support\Facades\Route;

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
