<?php

namespace App\Support;

use App\Models\GradingWeight;

class GradeCalculator
{
    /** Bobot bawaan (persen) bila guru belum menyimpan bobot. */
    public const DEFAULTS = ['assignment' => 20, 'quiz' => 20, 'uts' => 30, 'uas' => 30];

    public const LABELS = ['assignment' => 'Tugas', 'quiz' => 'Quiz', 'uts' => 'UTS', 'uas' => 'UAS'];

    /** KKM bawaan bila mapel belum diatur. */
    public const DEFAULT_KKM = 75;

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

    /**
     * Predikat A-D berdasarkan KKM. Interval = (100 - KKM) / 3.
     * D di bawah KKM, C mulai KKM, B mulai KKM + interval, A mulai KKM + 2 x interval.
     */
    public static function predicate(?float $score, int $kkm): ?string
    {
        if ($score === null) {
            return null;
        }

        $kkm = max(0, min(100, $kkm));
        $step = (100 - $kkm) / 3;

        if ($score < $kkm) {
            return 'D';
        }

        if ($score >= $kkm + 2 * $step) {
            return 'A';
        }

        return $score >= $kkm + $step ? 'B' : 'C';
    }

    /** Kelas badge untuk predikat. */
    public static function predicateBadge(?string $predicate): string
    {
        return match ($predicate) {
            'A' => 'badge-success',
            'B' => 'badge-primary',
            'C' => 'badge-warning',
            'D' => 'badge-danger',
            default => 'badge-muted',
        };
    }

    /** Keterangan batas predikat untuk satu KKM, contoh: "A >= 91.67 | B >= 83.33 | C >= 75 | D < 75". */
    public static function legend(int $kkm): string
    {
        $kkm = max(0, min(100, $kkm));
        $step = (100 - $kkm) / 3;
        $f = fn (float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        return 'A >= ' . $f($kkm + 2 * $step) . ' | B >= ' . $f($kkm + $step) . ' | C >= ' . $f((float) $kkm) . ' | D < ' . $f((float) $kkm);
    }
}
