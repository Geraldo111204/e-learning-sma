<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\ClassStudentController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\SemesterController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\TeachingAssignmentController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('semester', [SemesterController::class, 'show'])->name('semester.show');
        Route::post('semester/close', [SemesterController::class, 'close'])->name('semester.close');

        Route::get('promotion', [PromotionController::class, 'show'])->name('promotion.show');
        Route::post('promotion', [PromotionController::class, 'store'])->name('promotion.store');
        Route::get('users/import', [StudentImportController::class, 'create'])->name('users.import');
        Route::post('users/import', [StudentImportController::class, 'store'])->name('users.import.store');

        Route::patch('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('subjects', SubjectController::class)->except('show');
        Route::resource('academic-years', AcademicYearController::class)->except('show');

        Route::get('classes/{classroom}/students', [ClassStudentController::class, 'index'])->name('classes.students.index');
        Route::post('classes/{classroom}/students', [ClassStudentController::class, 'store'])->name('classes.students.store');
        Route::delete('classes/{classroom}/students/{student}', [ClassStudentController::class, 'destroy'])->name('classes.students.destroy');
        Route::resource('classes', ClassroomController::class)
            ->parameters(['classes' => 'classroom'])
            ->except('show');

        Route::resource('teaching-assignments', TeachingAssignmentController::class)->except('show');
    });