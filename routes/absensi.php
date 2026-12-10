<?php

use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Student\AttendanceController as StudentAttendanceController;
use App\Http\Controllers\Teacher\AttendanceController as TeacherAttendanceController;
use App\Http\Controllers\Student\PresenceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher/attendance')->name('teacher.attendance.')->group(function () {
    Route::get('/', [TeacherAttendanceController::class, 'index'])->name('index');
    Route::post('/sessions', [TeacherAttendanceController::class, 'store'])->name('store');
    Route::get('/recap', [TeacherAttendanceController::class, 'recap'])->name('recap');
    Route::get('/sessions/{session}', [TeacherAttendanceController::class, 'show'])->name('show');
    Route::put('/sessions/{session}', [TeacherAttendanceController::class, 'save'])->name('save');
    Route::get('/sessions/{session}/live', [TeacherAttendanceController::class, 'live'])->name('live');
    Route::post('/sessions/{session}/manual', [TeacherAttendanceController::class, 'manual'])->name('manual');
    Route::post('/sessions/{session}/open', [TeacherAttendanceController::class, 'open'])->name('open');
    Route::post('/sessions/{session}/unopen', [TeacherAttendanceController::class, 'unopen'])->name('unopen');
    Route::post('/sessions/{session}/close', [TeacherAttendanceController::class, 'close'])->name('close');
    Route::delete('/sessions/{session}', [TeacherAttendanceController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin/attendance')->name('admin.attendance.')->group(function () {
    Route::get('/', [AdminAttendanceController::class, 'index'])->name('index');
    Route::get('/export', [AdminAttendanceController::class, 'export'])->name('export');
    Route::get('/corrections', [AdminAttendanceController::class, 'corrections'])->name('corrections');
    Route::get('/sessions/{session}', [AdminAttendanceController::class, 'show'])->name('show');
    Route::post('/sessions/{session}/corrections', [AdminAttendanceController::class, 'correct'])->name('correct');
});

Route::middleware(['auth', 'role:siswa'])->prefix('student/attendance')->name('student.attendance.')->group(function () {
    Route::get('/', [StudentAttendanceController::class, 'index'])->name('index');
});

// Presensi mandiri siswa (terpisah dari rekap presensi di atas)
Route::middleware(['auth', 'role:siswa'])->prefix('student/presence')->name('student.presence.')->group(function () {
    Route::get('/', [PresenceController::class, 'index'])->name('index');
    Route::post('/{session}', [PresenceController::class, 'store'])->name('store');
});
