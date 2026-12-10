<?php

namespace App\Console\Commands;

use App\Support\QuizFinalizer;
use Illuminate\Console\Command;

class FinalizeExpiredQuizzes extends Command
{
    protected $signature = 'quizzes:finalize-expired';

    protected $description = 'Tutup otomatis percobaan quiz yang waktunya habis tetapi belum dikirim siswa';

    public function handle(): int
    {
        $count = QuizFinalizer::finalizeExpired();

        $this->info($count . ' percobaan quiz kedaluwarsa ditutup.');

        return self::SUCCESS;
    }
}
