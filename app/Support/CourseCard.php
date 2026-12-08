<?php

namespace App\Support;

use App\Models\TeachingAssignment;

/** Mengubah TeachingAssignment menjadi array "kartu mapel" yang dipakai halaman materi. */
class CourseCard
{
    private const COLORS = [
        ['#6C5CE7', '#a29bfe'], ['#0984e3', '#74b9ff'], ['#00b894', '#55efc4'],
        ['#e17055', '#fab1a0'], ['#e84393', '#fd79a8'], ['#d68910', '#f9ca74'],
    ];

    public static function make(TeachingAssignment $ta, int $index = 0): array
    {
        $ta->loadMissing(['subject', 'teacher', 'classroom']);

        $emoji = [
            'MTK' => "\u{1F4D0}", 'BIN' => "\u{1F4D6}", 'BIG' => "\u{1F30D}",
            'FIS' => "\u{26A1}", 'KIM' => "\u{1F9EA}", 'BIO' => "\u{1F9EC}", 'SEJ' => "\u{1F3DB}",
        ];

        return [
            'id' => (int) $ta->id,
            'subject' => $ta->subject->name,
            'code' => $ta->subject->code,
            'teacher' => $ta->teacher->name,
            'class' => $ta->classroom->name,
            'emoji' => $emoji[strtoupper($ta->subject->code)] ?? "\u{1F4DD}",
            'color' => self::COLORS[$index % count(self::COLORS)],
        ];
    }
}
