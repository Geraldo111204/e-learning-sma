<?php

use App\Http\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/ganti-password', [PasswordController::class, 'show'])->name('password.force');
    Route::put('/ganti-password', [PasswordController::class, 'update'])->name('password.force.update');
});
