<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DocumentDownloadController;
use Illuminate\Support\Facades\Route;

// El panel único (Filament) vive en /panel; la web pública es el frontend Next.js.
Route::get('/', fn () => redirect()->route('login'));

// Login único para todos los roles: todos entran al panel único, que muestra lo de su rol.
Route::get('/ingresar', [LoginController::class, 'show'])->name('login');
Route::post('/ingresar', [LoginController::class, 'store']);
Route::post('/salir', [LoginController::class, 'destroy'])->name('logout');

// Archivos del expediente: la sesión es la de los paneles.
Route::get('/expediente/{version}', DocumentDownloadController::class)->name('documents.download');

// Antes había un panel por rol: los enlaces viejos (por ejemplo, los de correos ya enviados)
// siguen al mismo lugar del panel único. Las rutas internas tienen los mismos nombres,
// salvo las solicitudes del comprador, que ahora son «mis-solicitudes».
Route::redirect('/mi-cuenta/solicitudes', '/panel/mis-solicitudes', 301);
Route::redirect('/mi-cuenta', '/panel/mis-solicitudes', 301);
Route::get('/{viejo}/{resto?}', fn (string $viejo, ?string $resto = null) => redirect('/panel'.($resto ? "/{$resto}" : ''), 301))
    ->where(['viejo' => 'admin|artista', 'resto' => '.*']);
