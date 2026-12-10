<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\RedirectResponse;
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

        return array_map('intval', $query->pluck('ta.id')->all());
    }

    /** Hentikan dengan 403 kalau quiz ini bukan milik guru yang login (semua periode). */
    protected function authorizeQuiz(Request $request, Quiz $quiz): void
    {
        abort_unless(
            in_array((int) $quiz->teaching_assignment_id, $this->teachingAssignmentIds($request, false), true),
            403
        );
    }

    /**
     * Untuk aksi yang mengubah quiz (ubah, hapus, tambah/ubah/hapus soal):
     * milik guru ini dan periodenya harus periode berjalan.
     * Mengembalikan redirect berisi pesan bila periodenya arsip, atau null bila boleh lanjut.
     */
    protected function guardEditableQuiz(Request $request, Quiz $quiz): ?RedirectResponse
    {
        $this->authorizeQuiz($request, $quiz);

        if (in_array((int) $quiz->teaching_assignment_id, $this->teachingAssignmentIds($request), true)) {
            return null;
        }

        return redirect()->route('teacher.quizzes.results', $quiz)
            ->with('error', 'Quiz dari periode arsip hanya bisa dilihat, tidak bisa diubah.');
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
