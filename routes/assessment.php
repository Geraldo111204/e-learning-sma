<?php

use App\Http\Controllers\Teacher\QuestionController;
use App\Http\Controllers\Teacher\QuizController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher/quizzes')->name('teacher.quizzes.')->group(function () {
    Route::get('/', [QuizController::class, 'index'])->name('index');
    Route::get('/create', [QuizController::class, 'create'])->name('create');
    Route::post('/', [QuizController::class, 'store'])->name('store');
    Route::get('/{quiz}/edit', [QuizController::class, 'edit'])->name('edit');
    Route::put('/{quiz}', [QuizController::class, 'update'])->name('update');
    Route::delete('/{quiz}', [QuizController::class, 'destroy'])->name('destroy');

    Route::post('/{quiz}/questions', [QuestionController::class, 'store'])->name('questions.store');
    Route::get('/{quiz}/questions/{question}/edit', [QuestionController::class, 'edit'])->name('questions.edit');
    Route::put('/{quiz}/questions/{question}', [QuestionController::class, 'update'])->name('questions.update');
    Route::delete('/{quiz}/questions/{question}', [QuestionController::class, 'destroy'])->name('questions.destroy');
});

// Hanya untuk pengembangan lokal (file ini sengaja tidak ikut Git).
if (app()->isLocal() && file_exists(__DIR__ . '/local_dev.php')) {
    require __DIR__ . '/local_dev.php';
}
require __DIR__ . '/assessment_student.php';

require __DIR__ . '/assessment_reports.php';
