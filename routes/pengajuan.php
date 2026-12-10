<?php

use App\Http\Controllers\Student\AttendanceRequestController as StudentRequests;
use App\Http\Controllers\Teacher\AttendanceRequestController as TeacherRequests;
use Illuminate\Support\Facades\Route;

// Pengajuan koreksi presensi: siswa mengajukan, guru memvalidasi.
Route::middleware(['auth', 'role:siswa'])->prefix('student/attendance-requests')->name('student.requests.')->group(function () {
    Route::get('/', [StudentRequests::class, 'index'])->name('index');
    Route::post('/records/{record}', [StudentRequests::class, 'store'])->name('store');
    Route::get('/{attendanceRequest}/file', [StudentRequests::class, 'file'])->name('file');
});

Route::middleware(['auth', 'role:guru'])->prefix('teacher/attendance-requests')->name('teacher.requests.')->group(function () {
    Route::get('/', [TeacherRequests::class, 'index'])->name('index');
    Route::post('/{attendanceRequest}/approve', [TeacherRequests::class, 'approve'])->name('approve');
    Route::post('/{attendanceRequest}/reject', [TeacherRequests::class, 'reject'])->name('reject');
    Route::get('/{attendanceRequest}/file', [TeacherRequests::class, 'file'])->name('file');
});
