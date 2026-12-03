<?php

use App\Http\Controllers\AuthController;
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
require __DIR__.'/admin.php';
require __DIR__.'/kelas.php';
require __DIR__.'/profil.php';
