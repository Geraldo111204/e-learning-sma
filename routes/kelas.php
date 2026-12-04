<?php

use App\Http\Controllers\Guru\ClassroomController as GuruClassroomController;
use App\Http\Controllers\Siswa\ClassroomController as SiswaClassroomController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])
    ->prefix('guru')
    ->name('guru.')
    ->group(function () {
        Route::get('classes', [GuruClassroomController::class, 'index'])->name('classes.index');
        Route::get('classes/{classroom}', [GuruClassroomController::class, 'show'])->name('classes.show');
    });

Route::middleware(['auth', 'role:siswa'])
    ->prefix('siswa')
    ->name('siswa.')
    ->group(function () {
        Route::get('classes', [SiswaClassroomController::class, 'index'])->name('classes.index');
        Route::get('classes/{classroom}', [SiswaClassroomController::class, 'show'])->name('classes.show');
    });