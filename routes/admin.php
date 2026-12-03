<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\SubjectController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::resource('subjects', SubjectController::class)->except('show');
        Route::resource('academic-years', AcademicYearController::class)->except('show');
        Route::resource('classes', ClassroomController::class)
            ->parameters(['classes' => 'classroom'])
            ->except('show');
    });