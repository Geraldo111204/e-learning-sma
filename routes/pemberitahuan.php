<?php

use App\Http\Controllers\NoticeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('notices')->name('notices.')->group(function () {
    Route::get('/', [NoticeController::class, 'index'])->name('index');
    Route::post('/read-all', [NoticeController::class, 'readAll'])->name('read-all');
    Route::post('/{notice}/read', [NoticeController::class, 'read'])->name('read');
});
