<?php

use App\Http\Controllers\Student\ExamController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:siswa'])->prefix('student/quizzes')->name('student.quizzes.')->group(function () {
    Route::get('/', [ExamController::class, 'index'])->name('index');
    Route::post('/{quiz}/start', [ExamController::class, 'start'])->name('start');
    Route::get('/{quiz}/take', [ExamController::class, 'take'])->name('take');
    Route::post('/{quiz}/submit', [ExamController::class, 'submit'])->name('submit');
    Route::get('/{quiz}/result', [ExamController::class, 'result'])->name('result');
});

Route::middleware(['auth', 'role:siswa'])->prefix('student')->name('student.')->group(function () {
    Route::get('/grades', [\App\Http\Controllers\Student\GradeController::class, 'index'])->name('grades.index');
});