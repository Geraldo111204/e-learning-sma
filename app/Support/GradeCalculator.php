<?php

namespace App\Support;

class GradeCalculator
{
    /** Bobot tugas bawaan (persen) bila guru belum menyimpan bobot. */
    public const DEFAULT_ASSIGNMENT_WEIGHT = 40;

    /**
     * Nilai akhir = (rata-rata tugas x bobot tugas + rata-rata ujian x bobot ujian) / 100.
     * Bila salah satu komponen belum ada, dipakai komponen yang tersedia.
     */
    public static function finalScore(?float $assignmentAverage, ?float $quizAverage, int $assignmentWeight): ?float
    {
        $quizWeight = 100 - $assignmentWeight;

        if ($assignmentAverage === null && $quizAverage === null) {
            return null;
        }
        if ($assignmentAverage === null) {
            return round($quizAverage, 2);
        }
        if ($quizAverage === null) {
            return round($assignmentAverage, 2);
        }

        return round(($assignmentAverage * $assignmentWeight + $quizAverage * $quizWeight) / 100, 2);
    }
}
