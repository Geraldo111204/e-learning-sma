<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\TeachingAssignmentController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::patch('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('subjects', SubjectController::class)->except('show');
        Route::resource('academic-years', AcademicYearController::class)->except('show');
        Route::resource('classes', ClassroomController::class)
            ->parameters(['classes' => 'classroom'])
            ->except('show');
        Route::resource('teaching-assignments', TeachingAssignmentController::class)->except('show');
    });