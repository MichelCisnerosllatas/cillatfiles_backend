<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Versiones de la API
|--------------------------------------------------------------------------
| Cada versión vive en routes/api/{version}, con un archivo por servicio.
*/
Route::prefix('v1')->group(base_path('routes/api/v1/index.php'));
