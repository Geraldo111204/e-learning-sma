<?php

namespace App\Support;

use App\Models\GradingWeight;

class GradeCalculator
{
    /** Bobot bawaan (persen) bila guru belum menyimpan bobot. */
    public const DEFAULTS = ['assignment' => 20, 'quiz' => 20, 'uts' => 30, 'uas' => 30];

    public const LABELS = ['assignment' => 'Tugas', 'quiz' => 'Quiz', 'uts' => 'UTS', 'uas' => 'UAS'];

    public static function weights(?GradingWeight $saved): array
    {
        return $saved ? [
            'assignment' => (int) $saved->assignment_weight,
            'quiz' => (int) $saved->quiz_weight,
            'uts' => (int) $saved->uts_weight,
            'uas' => (int) $saved->uas_weight,
        ] : self::DEFAULTS;
    }

    /**
     * Nilai akhir dihitung dari komponen yang sudah ada nilainya; bobotnya
     * dinormalkan, jadi komponen yang belum diisi tidak dianggap nol.
     */
    public static function finalScore(array $scores, array $weights): ?float
    {
        $sum = 0;
        $total = 0;

        foreach ($weights as $key => $weight) {
            if (($scores[$key] ?? null) !== null && $weight > 0) {
                $sum += $scores[$key] * $weight;
                $total += $weight;
            }
        }

        return $total > 0 ? round($sum / $total, 2) : null;
    }
}
