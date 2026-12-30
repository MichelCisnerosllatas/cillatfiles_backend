<?php

use App\Http\Controllers\v1\FileManagerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Administración de archivos y carpetas (públicos y privados) - todo con token
|--------------------------------------------------------------------------
| Complementa files.php: listar, mover, renombrar y manejar carpetas.
| La carpeta "billing" está bloqueada en ambos discos.
*/
Route::prefix('files/{visibility}')
    ->whereIn('visibility', ['public', 'private'])
    ->middleware('storage.auth')
    ->controller(FileManagerController::class)->group(function () {
        Route::get('/list', 'index');
        Route::patch('/move', 'move');

        Route::get('/folders', 'folders');
        Route::post('/folders', 'createFolder');
        Route::patch('/folders', 'moveFolder');
        Route::delete('/folders', 'deleteFolder');
    });
