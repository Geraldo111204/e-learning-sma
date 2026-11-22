<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dasar untuk semua controller guru di modul ujian.
 * Pengecekan role dan kepemilikan dikumpulkan di sini supaya mudah diganti
 * dengan middleware role milik Aldo nanti.
 */
abstract class TeacherController extends Controller
{
    /** ID teaching_assignments milik guru yang sedang login (hanya guru yang boleh masuk). */
    protected function teachingAssignmentIds(Request $request): array
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'guru', 403);

        return DB::table('teaching_assignments')
            ->where('teacher_id', $user->id)
            ->pluck('id')
            ->all();
    }

    /** Hentikan dengan 403 kalau ujian ini bukan milik guru yang login. */
    protected function authorizeQuiz(Request $request, Quiz $quiz): void
    {
        abort_unless(
            in_array($quiz->teaching_assignment_id, $this->teachingAssignmentIds($request)),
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