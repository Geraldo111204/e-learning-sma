<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClassStudentController extends Controller
{
    public function index(Classroom $classroom)
    {
        $classroom->load('academicYear');

        $members = $classroom->students()->orderBy('name')->get();

        $available = User::where('role', 'siswa')
            ->where('is_active', true)
            ->whereDoesntHave('classrooms', function ($q) use ($classroom) {
                $q->where('classes.academic_year_id', $classroom->academic_year_id);
            })
            ->orderBy('name')
            ->get();

        return view('admin.classes.students', compact('classroom', 'members', 'available'));
    }

    public function store(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('users', 'id')->where('role', 'siswa')],
        ], [
            'student_ids.required' => 'Pilih minimal satu siswa.',
            'student_ids.min' => 'Pilih minimal satu siswa.',
            'student_ids.*.exists' => 'Ada siswa yang dipilih tidak valid.',
        ]);

        $ids = array_unique($data['student_ids']);

        $inactive = User::whereIn('id', $ids)->where('is_active', false)->pluck('name');
        if ($inactive->isNotEmpty()) {
            return back()->with('error', 'Siswa nonaktif tidak bisa ditempatkan: ' . $inactive->implode(', ') . '.');
        }

        $alreadyPlaced = User::whereIn('id', $ids)
            ->whereHas('classrooms', function ($q) use ($classroom) {
                $q->where('classes.academic_year_id', $classroom->academic_year_id);
            })
            ->pluck('name');
        if ($alreadyPlaced->isNotEmpty()) {
            return back()->with('error', 'Sudah punya kelas di tahun ajaran ini: ' . $alreadyPlaced->implode(', ') . '.');
        }

        $classroom->students()->attach($ids);

        return back()->with('success', count($ids) . ' siswa berhasil ditempatkan di ' . $classroom->name . '.');
    }

    public function destroy(Classroom $classroom, User $student): RedirectResponse
    {
        $classroom->load('academicYear');

        // Harus benar-benar anggota kelas ini.
        if (! $classroom->students()->where('users.id', $student->id)->exists()) {
            return back()->with('error', $student->name . ' bukan anggota kelas ' . $classroom->name . '.');
        }

        // Keanggotaan kelas arsip adalah riwayat, tidak boleh diubah.
        if (! $classroom->academicYear->is_active) {
            return back()->with('error', 'Kelas ini milik tahun ajaran arsip, anggotanya tidak bisa diubah.');
        }

        $assignmentIds = $classroom->teachingAssignments()->pluck('id');

        $hasHistory = DB::table('submissions as s')->join('assignments as a', 'a.id', '=', 's.assignment_id')
                ->whereIn('a.teaching_assignment_id', $assignmentIds)->where('s.student_id', $student->id)->exists()
            || DB::table('quiz_attempts as qa')->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
                ->whereIn('q.teaching_assignment_id', $assignmentIds)->where('qa.student_id', $student->id)->exists()
            || DB::table('exam_scores')->whereIn('teaching_assignment_id', $assignmentIds)->where('student_id', $student->id)->exists()
            || DB::table('attendance_records as r')->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
                ->whereIn('s.teaching_assignment_id', $assignmentIds)->where('r.student_id', $student->id)->exists();

        if ($hasHistory) {
            return back()->with('error', $student->name . ' sudah punya tugas, nilai, atau presensi di kelas ini, jadi tidak bisa dikeluarkan supaya riwayatnya tidak hilang.');
        }

        $classroom->students()->detach($student->id);

        return back()->with('success', $student->name . ' dikeluarkan dari ' . $classroom->name . '.');
    }
}
