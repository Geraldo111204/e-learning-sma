<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dasar untuk semua controller guru di modul quiz.
 * Pengecekan role dan kepemilikan dikumpulkan di sini supaya mudah diganti
 * dengan middleware role milik Aldo nanti.
 */
abstract class TeacherController extends Controller
{
    /**
     * ID teaching_assignments milik guru yang sedang login (hanya guru yang boleh masuk).
     * Secara bawaan hanya periode berjalan (tahun ajaran aktif + semester aktif).
     * Pakai $activeOnly = false untuk semua periode, misalnya mengecek kepemilikan.
     */
    protected function teachingAssignmentIds(Request $request, bool $activeOnly = true): array
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'guru', 403);

        $query = DB::table('teaching_assignments as ta')->where('ta.teacher_id', $user->id);

        if ($activeOnly) {
            $query->join('classes as c', 'c.id', '=', 'ta.class_id')
                ->join('academic_years as ay', 'ay.id', '=', 'c.academic_year_id')
                ->where('ay.is_active', true)
                ->whereColumn('ta.semester', 'ay.active_semester');
        }

        return $query->pluck('ta.id')->all();
    }

    /** Hentikan dengan 403 kalau quiz ini bukan milik guru yang login (semua periode). */
    protected function authorizeQuiz(Request $request, Quiz $quiz): void
    {
        abort_unless(
            in_array($quiz->teaching_assignment_id, $this->teachingAssignmentIds($request, false)),
            403
        );
    }

    /** Daftar label "Mapel - Kelas" untuk dropdown, kuncinya teaching_assignment_id. */
    protected function assignmentLabels(array $ids): array
    {
        return DB::table('teaching_assignments as ta')
            ->join('classes as c', 'c.id', '=', 'ta.class_id')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->whereIn('ta.id', $ids)
            ->orderBy('s.name')
            ->get(['ta.id', 'c.name as class_name', 's.name as subject_name'])
            ->mapWithKeys(fn ($row) => [$row->id => $row->subject_name . ' - ' . $row->class_name])
            ->all();
    }
}