<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = auth()->user();

    return $user
        ? redirect()->route($user->role . '.dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'role:admin'])->get('/admin', [DashboardController::class, 'admin'])->name('admin.dashboard');
Route::middleware(['auth', 'role:guru'])->get('/guru', [DashboardController::class, 'guru'])->name('guru.dashboard');
Route::middleware(['auth', 'role:siswa'])->get('/siswa', [DashboardController::class, 'siswa'])->name('siswa.dashboard');

// Akademik dan akun (Aldo)
require __DIR__.'/admin.php';
require __DIR__.'/kelas.php';
require __DIR__.'/profil.php';

// Materi (Daniel) dan tugas
require __DIR__.'/materi.php';
require __DIR__.'/tugas.php';

// Ujian dan penilaian (Riski)
require __DIR__.'/assessment.php';
require __DIR__.'/assessment_student.php';
require __DIR__.'/assessment_reports.php';

// Pemberitahuan (semua role)
require __DIR__.'/pemberitahuan.php';

// Peringatan siswa (admin dan siswa)
require __DIR__.'/peringatan.php';

// Absensi (guru, admin, siswa)
require __DIR__.'/absensi.php';

// Keamanan akun (ganti password wajib, lupa password)
require __DIR__.'/keamanan.php';

// Pengajuan koreksi presensi
require __DIR__.'/pengajuan.php';
