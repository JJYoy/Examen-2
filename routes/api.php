<?php

use App\Http\Controllers\ReservaController;
use Illuminate\Support\Facades\Route;

// Endpoint público solicitado por el examen.
Route::post('/reservas', [ReservaController::class, 'store'])->name('reservas.store');
