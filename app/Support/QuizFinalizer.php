<?php

namespace App\Support;

use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Satu sumber logika batas waktu dan finalisasi percobaan quiz (dipakai controller siswa dan command terjadwal). */
class QuizFinalizer
{
    /** Toleransi keterlambatan kirim jawaban (detik) setelah waktu habis. */
    public const GRACE_SECONDS = 60;

    /** Batas akhir pengerjaan: yang lebih awal antara durasi dan waktu tutup quiz. */
    public static function deadline(QuizAttempt $attempt, Quiz $quiz): CarbonInterface
    {
        $byDuration = $attempt->started_at->copy()->addMinutes($quiz->duration_minutes);

        return $byDuration->lt($quiz->end_at) ? $byDuration : $quiz->end_at->copy();
    }

    public static function isExpired(QuizAttempt $attempt, Quiz $quiz): bool
    {
        return now()->gt(self::deadline($attempt, $quiz)->addSeconds(self::GRACE_SECONDS));
    }

    /**
     * Menyimpan jawaban. Pilihan ganda dinilai otomatis (kebenaran selalu dibaca
     * dari database); bila ada essay terisi, nilai menunggu guru.
     */
    public static function finalize(QuizAttempt $attempt, Quiz $quiz, array $answers, array $essays = []): void
    {
        DB::transaction(function () use ($attempt, $quiz, $answers, $essays) {
            $locked = QuizAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (! $locked || $locked->submitted_at) {
                return;
            }

            $questions = $quiz->questions()->get(['id', 'type']);
            $options = QuizOption::whereIn('question_id', $questions->pluck('id'))
                ->get(['id', 'question_id', 'is_correct'])
                ->keyBy('id');

            foreach ($answers as $questionId => $optionId) {
                $option = $options->get((int) $optionId);

                // Pilihan harus ada di quiz ini dan memang milik soal yang dijawab.
                if (! $option || $option->question_id !== (int) $questionId) {
                    continue;
                }

                QuizAnswer::create([
                    'quiz_attempt_id' => $locked->id,
                    'question_id' => $option->question_id,
                    'quiz_option_id' => $option->id,
                    'is_correct' => $option->is_correct,
                ]);
            }

            foreach ($questions->where('type', 'essay') as $question) {
                $text = trim((string) ($essays[$question->id] ?? ''));

                if ($text !== '') {
                    QuizAnswer::create([
                        'quiz_attempt_id' => $locked->id,
                        'question_id' => $question->id,
                        'essay_text' => $text,
                    ]);
                }
            }

            $locked->update(['submitted_at' => now()]);
            QuizScore::refresh($locked);
        });
    }

    /** Menutup semua percobaan yang waktunya habis tetapi belum dikirim. Mengembalikan jumlah yang diproses. */
    public static function finalizeExpired(): int
    {
        $count = 0;

        QuizAttempt::whereNull('submitted_at')
            ->with('quiz')
            ->chunkById(100, function ($attempts) use (&$count) {
                foreach ($attempts as $attempt) {
                    if ($attempt->quiz && self::isExpired($attempt, $attempt->quiz)) {
                        self::finalize($attempt, $attempt->quiz, []);
                        $count++;
                    }
                }
            });

        return $count;
    }
}
