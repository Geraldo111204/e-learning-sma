<?php

namespace App\Support;

/**
 * DATA DUMMY sementara.
 * Nanti diganti query dari users, classes, subjects, teaching_assignments (punya Aldo).
 */
class DummyAcademic
{
    public static function student(): array
    {
        return ['name' => 'Daniel', 'class' => 'X-1', 'year' => '2026/2027'];
    }

    public static function teachingAssignments(): array
    {
        return [
            ['id' => 1, 'subject' => 'English',     'code' => 'ENG-10', 'teacher' => 'Ms. Clara Wijaya',   'class' => 'X-1', 'emoji' => '📖', 'color' => ['#6C5CE7', '#a29bfe']],
            ['id' => 2, 'subject' => 'Mathematics', 'code' => 'MAT-10', 'teacher' => 'Mr. Budi Santoso',   'class' => 'X-1', 'emoji' => '📐', 'color' => ['#0984e3', '#74b9ff']],
            ['id' => 3, 'subject' => 'Biology',     'code' => 'BIO-10', 'teacher' => 'Mrs. Sari Dewi',     'class' => 'X-1', 'emoji' => '🧬', 'color' => ['#00b894', '#55efc4']],
            ['id' => 4, 'subject' => 'Physics',     'code' => 'PHY-10', 'teacher' => 'Mr. Andi Pratama',   'class' => 'X-1', 'emoji' => '⚡', 'color' => ['#e17055', '#fab1a0']],
            ['id' => 5, 'subject' => 'Chemistry',   'code' => 'CHE-10', 'teacher' => 'Mrs. Maya Lestari',  'class' => 'X-1', 'emoji' => '🧪', 'color' => ['#e84393', '#fd79a8']],
            ['id' => 6, 'subject' => 'History',     'code' => 'HIS-10', 'teacher' => 'Mr. Rudi Hartono',   'class' => 'X-1', 'emoji' => '🏛️', 'color' => ['#d68910', '#f9ca74']],
        ];
    }
}