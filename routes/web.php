<?php

use App\Http\Controllers\AuthController;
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

Route::middleware(['auth', 'role:admin'])->get('/admin', fn () => view('dashboard', ['title' => 'Dashboard Admin']))->name('admin.dashboard');
Route::middleware(['auth', 'role:guru'])->get('/guru', fn () => view('dashboard', ['title' => 'Dashboard Guru']))->name('guru.dashboard');
Route::middleware(['auth', 'role:siswa'])->get('/siswa', fn () => view('dashboard', ['title' => 'Dashboard Siswa']))->name('siswa.dashboard');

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