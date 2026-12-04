<?php

use App\Http\Controllers\Student\AssignmentController as StudentAssignmentController;
use App\Http\Controllers\Teacher\AssignmentController as TeacherAssignmentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher/assignments')->name('teacher.assignments.')->group(function () {
    Route::get('/', [TeacherAssignmentController::class, 'index'])->name('index');
    Route::get('/create', [TeacherAssignmentController::class, 'create'])->name('create');
    Route::post('/', [TeacherAssignmentController::class, 'store'])->name('store');
    Route::get('/{assignment}', [TeacherAssignmentController::class, 'show'])->name('show');
    Route::get('/{assignment}/edit', [TeacherAssignmentController::class, 'edit'])->name('edit');
    Route::put('/{assignment}', [TeacherAssignmentController::class, 'update'])->name('update');
    Route::delete('/{assignment}', [TeacherAssignmentController::class, 'destroy'])->name('destroy');
    Route::get('/{assignment}/attachment', [TeacherAssignmentController::class, 'attachment'])->name('attachment');
    Route::put('/{assignment}/submissions/{submission}', [TeacherAssignmentController::class, 'grade'])->name('grade');
    Route::get('/{assignment}/submissions/{submission}/download', [TeacherAssignmentController::class, 'downloadSubmission'])->name('submissions.download');
});

Route::middleware(['auth', 'role:siswa'])->prefix('student/assignments')->name('student.assignments.')->group(function () {
    Route::get('/', [StudentAssignmentController::class, 'index'])->name('index');
    Route::get('/{assignment}', [StudentAssignmentController::class, 'show'])->name('show');
    Route::post('/{assignment}/submit', [StudentAssignmentController::class, 'submit'])->name('submit');
    Route::get('/{assignment}/attachment', [StudentAssignmentController::class, 'attachment'])->name('attachment');
    Route::get('/{assignment}/my-file', [StudentAssignmentController::class, 'myFile'])->name('myfile');
});
