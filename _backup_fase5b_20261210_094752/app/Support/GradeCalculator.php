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

    /** Apakah tugas/quiz yang tidak dikerjakan dihitung 0 (pilihan guru di halaman Bobot Nilai). */
    public static function countsMissingAsZero(?GradingWeight $saved): bool
    {
        return (bool) ($saved?->count_missing_as_zero);
    }

    /**
     * Nilai akhir dihitung dari komponen yang sudah ada nilainya; bobotnya
     * dinormalkan, jadi komponen yang belum diisi tidak dianggap nol.
     * Gunakan summary() bila perlu tahu apakah nilainya sudah lengkap.
     */
    public static function finalScore(array $scores, array $weights): ?float
    {
        return self::summary($scores, $weights)['final'];
    }

    /**
     * Mengembalikan ['final' => ?float, 'complete' => bool].
     * "complete" berarti semua komponen yang bobotnya lebih dari 0 sudah punya nilai.
     */
    public static function summary(array $scores, array $weights): array
    {
        $sum = 0;
        $total = 0;
        $complete = true;

        foreach ($weights as $key => $weight) {
            if ($weight <= 0) {
                continue;
            }

            if (($scores[$key] ?? null) === null) {
                $complete = false;
                continue;
            }

            $sum += $scores[$key] * $weight;
            $total += $weight;
        }

        return [
            'final' => $total > 0 ? round($sum / $total, 2) : null,
            'complete' => $complete && $total > 0,
        ];
    }
}
