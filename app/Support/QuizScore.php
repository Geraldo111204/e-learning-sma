<?php

namespace App\Support;

use App\Models\Question;
use App\Models\QuizAttempt;

class QuizScore
{
    /**
     * Setiap soal berbobot sama. Pilihan ganda bernilai 0 atau 100, essay 0-100.
     * Selama masih ada essay terjawab yang belum dinilai, nilai dibiarkan kosong.
     */
    public static function refresh(QuizAttempt $attempt): void
    {
        $answers = $attempt->answers()->get();

        if ($answers->contains(fn ($a) => $a->essay_text !== null && $a->essay_score === null)) {
            $attempt->update(['score' => null]);

            return;
        }

        $total = Question::where('quiz_id', $attempt->quiz_id)->count();
        $points = $answers->sum(fn ($a) => $a->essay_text !== null ? (float) $a->essay_score : ($a->is_correct ? 100 : 0));

        $attempt->update(['score' => $total > 0 ? round($points / $total, 2) : 0]);
    }
}
