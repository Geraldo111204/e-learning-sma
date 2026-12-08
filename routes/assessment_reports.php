<?php

use App\Http\Controllers\Teacher\GradingWeightController;
use App\Http\Controllers\Teacher\QuizResultController;
use App\Http\Controllers\Teacher\RecapController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/quizzes/{quiz}/results', [QuizResultController::class, 'show'])->name('quizzes.results');

    Route::get('/grading-weights', [GradingWeightController::class, 'index'])->name('weights.index');
    Route::put('/grading-weights/{assignment}', [GradingWeightController::class, 'update'])->name('weights.update');

    Route::get('/recap', [RecapController::class, 'index'])->name('recap.index');
});