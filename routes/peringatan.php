<?php

use App\Http\Controllers\Admin\StudentWarningController;
use App\Http\Controllers\Student\WarningController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])->prefix('admin/warnings')->name('admin.warnings.')->group(function () {
    Route::get('/', [StudentWarningController::class, 'index'])->name('index');
    Route::get('/create', [StudentWarningController::class, 'create'])->name('create');
    Route::post('/', [StudentWarningController::class, 'store'])->name('store');
    Route::get('/students/{student}', [StudentWarningController::class, 'student'])->name('student');
    Route::patch('/{warning}/revoke', [StudentWarningController::class, 'revoke'])->name('revoke');
});

Route::middleware(['auth', 'role:siswa'])->prefix('student/warnings')->name('student.warnings.')->group(function () {
    Route::get('/', [WarningController::class, 'index'])->name('index');
    Route::post('/{warning}/acknowledge', [WarningController::class, 'acknowledge'])->name('acknowledge');
});
