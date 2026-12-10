<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Menutup percobaan quiz yang waktunya habis (scheduler harus berjalan tiap menit).
Schedule::command('quizzes:finalize-expired')->everyMinute()->withoutOverlapping();

// Backup harian database dan berkas privat (lihat config/backup.php).
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping();
