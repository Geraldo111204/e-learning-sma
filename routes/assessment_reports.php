<?php

use App\Http\Controllers\Teacher\GradingWeightController;
use App\Http\Controllers\Teacher\QuizResultController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/quizzes/{quiz}/results', [QuizResultController::class, 'show'])->name('quizzes.results');

    Route::get('/grading-weights', [GradingWeightController::class, 'index'])->name('weights.index');
    Route::put('/grading-weights/{assignment}', [GradingWeightController::class, 'update'])->name('weights.update');
});