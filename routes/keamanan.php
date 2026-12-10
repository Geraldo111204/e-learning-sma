<?php

use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;

// Lupa password: hanya untuk tamu (belum masuk).
Route::middleware('guest')->group(function () {
    Route::get('/lupa-password', [ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('/lupa-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.request.send');
});

// Ganti password wajib (akun baru atau hasil reset).
Route::middleware('auth')->group(function () {
    Route::get('/ganti-password', [PasswordController::class, 'show'])->name('password.force');
    Route::put('/ganti-password', [PasswordController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('password.force.update');
});
