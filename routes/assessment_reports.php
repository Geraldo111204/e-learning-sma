<?php

use App\Http\Controllers\Teacher\GradingWeightController;
use App\Http\Controllers\Teacher\QuizResultController;
use App\Http\Controllers\Teacher\RecapController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/quizzes/{quiz}/results', [QuizResultController::class, 'show'])->name('quizzes.results');

    Route::get('/quizzes/{quiz}/attempts/{attempt}', [QuizResultController::class, 'review'])->name('quizzes.review');
    Route::put('/quizzes/{quiz}/attempts/{attempt}', [QuizResultController::class, 'grade'])->name('quizzes.grade');
    Route::put('/recap/{assignment}/exams', [RecapController::class, 'storeExams'])->name('recap.exams');
    Route::get('/recap/{assignment}/export', [RecapController::class, 'export'])->name('recap.export');
    Route::get('/recap/{assignment}/print', [RecapController::class, 'print'])->name('recap.print');

    Route::get('/grading-weights', [GradingWeightController::class, 'index'])->name('weights.index');
    Route::put('/grading-weights/{assignment}', [GradingWeightController::class, 'update'])->name('weights.update');

    Route::get('/recap', [RecapController::class, 'index'])->name('recap.index');
});
