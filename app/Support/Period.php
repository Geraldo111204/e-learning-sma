<?php

namespace App\Support;

use App\Models\AcademicYear;
use Illuminate\Support\Facades\DB;

/** Satu tempat untuk urusan periode (tahun ajaran + semester). */
class Period
{
    public static function label(int $semester): string
    {
        return $semester === 2 ? 'Genap' : 'Ganjil';
    }

    public static function active(): ?AcademicYear
    {
        return AcademicYear::where('is_active', true)->first();
    }

    /**
     * Pilihan periode dari penugasan yang diberikan, terbaru lebih dulu.
     * Mengembalikan [daftar [key => label], key terpilih, id penugasan periode itu, apakah periode berjalan].
     */
    public static function choose(array $assignmentIds, ?string $requested): array
    {
        $rows = DB::table('teaching_assignments as ta')
            ->join('classes as c', 'c.id', '=', 'ta.class_id')
            ->join('academic_years as ay', 'ay.id', '=', 'c.academic_year_id')
            ->whereIn('ta.id', $assignmentIds)
            ->orderByDesc('ay.start_date')
            ->orderByDesc('ta.semester')
            ->get(['ta.id', 'ta.semester', 'ay.id as year_id', 'ay.name', 'ay.is_active', 'ay.active_semester']);

        $options = [];
        $ids = [];
        $current = null;

        foreach ($rows as $row) {
            $key = $row->year_id . '-' . $row->semester;
            $running = $row->is_active && (int) $row->semester === (int) $row->active_semester;
            $options[$key] = $row->name . ' ' . self::label((int) $row->semester) . ($running ? ' (berjalan)' : '');
            $ids[$key][] = $row->id;
            if ($running) {
                $current = $key;
            }
        }

        $selected = $requested !== null && isset($options[$requested])
            ? $requested
            : ($current ?? array_key_first($options));

        return [$options, $selected, $selected === null ? [] : $ids[$selected], $selected !== null && $selected === $current];
    }
}
