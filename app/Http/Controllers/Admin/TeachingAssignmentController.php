<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\ExamScore;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TeachingAssignmentController extends Controller
{
    public function index(Request $request)
    {
        $classId = $request->query('class_id');

        $assignments = TeachingAssignment::effective()->with(['classroom.academicYear', 'subject', 'teacher'])
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->get()
            ->sortBy([
                ['classroom.academic_year_id', 'desc'],
                ['classroom.grade_level', 'asc'],
                ['classroom.name', 'asc'],
                ['subject.name', 'asc'],
            ])
            ->values();

        return view('admin.teaching-assignments.index', [
            'assignments' => $assignments,
            'classes' => $this->classes(),
            'classId' => $classId,
        ]);
    }

    public function create()
    {
        $assignment = new TeachingAssignment();

        $activeYearId = AcademicYear::where('is_active', true)->value('id');
        $assignment->class_id = request()->query('class_id')
            ?: Classroom::where('academic_year_id', $activeYearId)->orderBy('grade_level')->orderBy('name')->value('id');

        return view('admin.teaching-assignments.form', $this->formData($assignment));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        // Penugasan baru selalu masuk ke semester yang sedang berjalan di tahun ajaran kelasnya.
        $data['semester'] = $this->semesterOf((int) $data['class_id']);

        TeachingAssignment::create($data);

        return redirect()->route('admin.teaching-assignments.index')
            ->with('success', 'Penugasan guru berhasil ditambahkan.');
    }

    public function edit(TeachingAssignment $teachingAssignment)
    {
        return view('admin.teaching-assignments.form', $this->formData($teachingAssignment));
    }

    public function update(Request $request, TeachingAssignment $teachingAssignment): RedirectResponse
    {
        $data = $this->validated($request, $teachingAssignment);

        $moved = (int) $data['class_id'] !== (int) $teachingAssignment->class_id
            || (int) $data['subject_id'] !== (int) $teachingAssignment->subject_id;

        if ($moved && $this->hasContent($teachingAssignment)) {
            return back()->withInput()->with('error', 'Penugasan ini sudah punya materi, tugas, quiz, presensi, atau nilai. Kelas dan mapel tidak bisa dipindah, hanya gurunya yang bisa diganti.');
        }

        $teachingAssignment->update($data);

        return redirect()->route('admin.teaching-assignments.index')
            ->with('success', 'Penugasan guru berhasil diperbarui.');
    }

    public function destroy(TeachingAssignment $teachingAssignment): RedirectResponse
    {
        if ($this->hasContent($teachingAssignment)) {
            return back()->with('error', 'Penugasan ini sudah dipakai data lain (materi, tugas, quiz, presensi, atau nilai), jadi tidak bisa dihapus.');
        }

        try {
            $teachingAssignment->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'Penugasan ini sudah dipakai data lain, jadi tidak bisa dihapus.');
        }

        return redirect()->route('admin.teaching-assignments.index')
            ->with('success', 'Penugasan guru berhasil dihapus.');
    }

    private function hasContent(TeachingAssignment $assignment): bool
    {
        return $assignment->materials()->exists()
            || $assignment->tasks()->exists()
            || $assignment->quizzes()->exists()
            || ExamScore::where('teaching_assignment_id', $assignment->id)->exists()
            || AttendanceSession::where('teaching_assignment_id', $assignment->id)->exists();
    }

    private function classes()
    {
        return Classroom::with('academicYear')
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();
    }

    /** Semester yang sedang berjalan pada tahun ajaran milik kelas ini (bawaan 1). */
    private function semesterOf(int $classId): int
    {
        return (int) (Classroom::with('academicYear')->find($classId)?->academicYear?->active_semester ?? 1);
    }

    private function formData(TeachingAssignment $assignment): array
    {
        $teachers = User::where('role', 'guru')
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $assignment->teacher_id))
            ->orderBy('name')
            ->get();

        return [
            'assignment' => $assignment,
            'classes' => $this->classes(),
            'subjects' => Subject::orderBy('name')->get(),
            'teachers' => $teachers,
        ];
    }

    private function validated(Request $request, ?TeachingAssignment $assignment = null): array
    {
        return $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'subject_id' => [
                'required', 'exists:subjects,id',
                Rule::unique('teaching_assignments', 'subject_id')
                    ->where('class_id', $request->input('class_id'))
                    ->where('semester', $assignment?->semester ?? $this->semesterOf((int) $request->input('class_id')))
                    ->ignore($assignment?->id),
            ],
            'teacher_id' => ['required', Rule::exists('users', 'id')->where('role', 'guru')],
        ], [
            'class_id.required' => 'Kelas wajib dipilih.',
            'subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'subject_id.unique' => 'Mata pelajaran ini sudah punya guru di kelas tersebut.',
            'teacher_id.required' => 'Guru wajib dipilih.',
            'teacher_id.exists' => 'Guru yang dipilih tidak valid.',
        ]);
    }
}
