<?php

use App\Http\Controllers\ReservaController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Endpoint solicitado por el examen, registrado en las rutas web.
Route::post('/reservas', [ReservaController::class, 'store'])->name('reservas.store');
