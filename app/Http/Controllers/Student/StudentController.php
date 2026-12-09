<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dasar untuk controller siswa di modul quiz.
 * Pengecekan role dan keanggotaan kelas dikumpulkan di sini supaya mudah
 * diganti dengan middleware role milik Aldo nanti.
 */
abstract class StudentController extends Controller
{
    /** Hanya role siswa yang boleh masuk. */
    protected function student(Request $request): User
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'siswa', 403);

        return $user;
    }

    /**
     * ID teaching_assignments dari kelas tempat siswa ini terdaftar.
     * Secara bawaan hanya periode berjalan (tahun ajaran aktif + semester aktif).
     * Pakai $activeOnly = false untuk semua periode (riwayat dan pengecekan akses).
     */
    protected function myAssignmentIds(int $studentId, bool $activeOnly = true): array
    {
        $query = DB::table('teaching_assignments as ta')
            ->join('class_members as cm', 'cm.class_id', '=', 'ta.class_id')
            ->where('cm.student_id', $studentId);

        if ($activeOnly) {
            $query->join('classes as c', 'c.id', '=', 'ta.class_id')
                ->join('academic_years as ay', 'ay.id', '=', 'c.academic_year_id')
                ->where('ay.is_active', true)
                ->whereColumn('ta.semester', 'ay.active_semester');
        }

        return $query->pluck('ta.id')->all();
    }

    /** Quiz harus dipublikasikan dan berada di kelas siswa ini (semua periode). */
    protected function authorizeQuiz(Request $request, Quiz $quiz): User
    {
        $user = $this->student($request);

        abort_unless($quiz->is_published, 404);
        abort_unless(
            in_array($quiz->teaching_assignment_id, $this->myAssignmentIds($user->id, false)),
            403
        );

        return $user;
    }

    /** Label "Mapel - Kelas", kuncinya teaching_assignment_id. */
    protected function assignmentLabels(array $ids): array
    {
        return DB::table('teaching_assignments as ta')
            ->join('classes as c', 'c.id', '=', 'ta.class_id')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->whereIn('ta.id', $ids)
            ->get(['ta.id', 'c.name as class_name', 's.name as subject_name'])
            ->mapWithKeys(fn ($row) => [$row->id => $row->subject_name . ' - ' . $row->class_name])
            ->all();
    }
}