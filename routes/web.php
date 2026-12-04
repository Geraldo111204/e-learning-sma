<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\TeacherMaterialController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = auth()->user();

    return $user
        ? redirect()->route($user->role . '.dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'role:admin'])->get('/admin', [DashboardController::class, 'admin'])->name('admin.dashboard');
Route::middleware(['auth', 'role:guru'])->get('/guru', [DashboardController::class, 'guru'])->name('guru.dashboard');
Route::middleware(['auth', 'role:siswa'])->get('/siswa', [DashboardController::class, 'siswa'])->name('siswa.dashboard');

require __DIR__.'/admin.php';
require __DIR__.'/kelas.php';
require __DIR__.'/profil.php';

// Materi (Daniel)
// Siswa
Route::get('/materials', [MaterialController::class, 'index'])->name('materials.index');
Route::get('/materials/{material}/download', [MaterialController::class, 'download'])->name('materials.download');

// Guru (sementara tanpa login/role, hanya lewat tombol)
Route::prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/materials', [TeacherMaterialController::class, 'index'])->name('materials.index');
    Route::post('/materials', [TeacherMaterialController::class, 'store'])->name('materials.store');
    Route::put('/materials/{material}', [TeacherMaterialController::class, 'update'])->name('materials.update');
    Route::delete('/materials/{material}', [TeacherMaterialController::class, 'destroy'])->name('materials.destroy');
});

// Modul ujian dan penilaian (Riski)
require __DIR__ . '/assessment.php';