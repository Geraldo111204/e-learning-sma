<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Notice;
use App\Models\Quiz;
use App\Models\StudentWarning;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\AttendanceStats;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function admin()
    {
        $year = Period::active();
        $yearId = $year?->id ?? 0;

        $classes = Classroom::where('academic_year_id', $yearId)
            ->withCount(['members', 'teachingAssignments' => fn ($q) => $q->where('semester', $year?->active_semester ?? 1)])
            ->orderBy('grade_level')->orderBy('name')->get();

        $teachers = User::where('role', 'guru')->where('is_active', true)->count();
        $students = User::where('role', 'siswa')->where('is_active', true)->count();
        $subjects = Subject::count();

        // Siswa lulusan (pernah di kelas XII tahun sebelumnya) tidak perlu ditempatkan lagi.
        $unplaced = User::where('role', 'siswa')->where('is_active', true)
            ->whereDoesntHave('classrooms', fn ($q) => $q->where('classes.academic_year_id', $yearId))
            ->whereDoesntHave('classrooms', fn ($q) => $q->where('classes.grade_level', 12))
            ->count();

        $steps = [
            ['Aktifkan tahun ajaran', (bool) $year, route('admin.academic-years.index')],
            ['Tambah mata pelajaran', $subjects > 0, route('admin.subjects.index')],
            ['Buat kelas tahun ajaran aktif', $classes->isNotEmpty(), route('admin.classes.index')],
            ['Daftarkan akun guru', $teachers > 0, route('admin.users.import', 'guru')],
            ['Daftarkan akun siswa', $students > 0, route('admin.users.import', 'siswa')],
            ['Tempatkan semua siswa ke kelas', $students > 0 && $unplaced === 0, route('admin.classes.index')],
            ['Tugaskan guru di setiap kelas', $classes->isNotEmpty() && $classes->every(fn ($c) => $c->teaching_assignments_count > 0), route('admin.teaching-assignments.index')],
        ];

        $panel = GradeCompleteness::panel();

        return view('dashboards.admin', compact('year', 'classes', 'teachers', 'students', 'subjects', 'unplaced', 'steps') + [
            'groups' => $panel['groups'],
            'summary' => $panel['summary'],
            'last' => $panel['last'],
        ]);
    }

    public function guru(Request $request)
    {
        $user = $request->user();
        $year = Period::active();

        $assignments = TeachingAssignment::where('teacher_id', $user->id)
            ->current()
            ->with(['subject', 'classroom' => fn ($q) => $q->withCount('students')])
            ->get()
            ->sortBy(fn ($ta) => sprintf('%02d %s %s', $ta->classroom->grade_level, $ta->classroom->name, $ta->subject->name))
            ->values();

        $ids = $assignments->pluck('id');

        $toGrade = Submission::whereNull('graded_at')
            ->whereHas('assignment', fn ($q) => $q->whereIn('teaching_assignment_id', $ids))
            ->with(['assignment', 'student'])
            ->oldest('submitted_at')
            ->get();

        $essays = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->join('users as u', 'u.id', '=', 'qa.student_id')
            ->whereIn('q.teaching_assignment_id', $ids)
            ->whereNotNull('qa.submitted_at')
            ->whereNull('qa.score')
            ->orderBy('qa.submitted_at')
            ->get(['qa.id', 'q.id as quiz_id', 'q.title', 'u.name']);

        $drafts = Quiz::whereIn('teaching_assignment_id', $ids)->where('is_published', false)->get();

        // Pengingat dari admin yang belum dibaca, dan checklist kelengkapan kelas guru ini.
        $reminders = Notice::where('recipient_id', $user->id)
            ->where('type', 'grade_reminder')
            ->whereNull('read_at')
            ->with('sender:id,name')
            ->latest()
            ->get();

        $checklist = $year
            ? GradeCompleteness::forPeriod($year, (int) $year->active_semester, (int) $user->id)
            : collect();

        return view('dashboards.guru', [
            'year' => $year,
            'assignments' => $assignments,
            'studentCount' => $assignments->unique('class_id')->sum(fn ($ta) => $ta->classroom->students_count),
            'toGrade' => $toGrade,
            'essays' => $essays,
            'drafts' => $drafts,
            'reminders' => $reminders,
            'checklist' => $checklist,
        ]);
    }

    public function siswa(Request $request)
    {
        $studentId = $request->user()->id;

        $classroom = Classroom::whereHas('students', fn ($q) => $q->where('users.id', $studentId))
            ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
            ->with('academicYear')
            ->first();

        $assignments = $classroom
            ? $classroom->teachingAssignments()->current()->with(['subject', 'teacher'])->get()->sortBy('subject.name')->values()
            : collect();

        $ids = $assignments->pluck('id');

        $tasks = Assignment::whereIn('teaching_assignment_id', $ids)
            ->where('is_published', true)
            ->where('deadline_at', '>=', now())
            ->whereDoesntHave('submissions', fn ($q) => $q->where('student_id', $studentId))
            ->orderBy('deadline_at')
            ->get();

        $quizzes = Quiz::whereIn('teaching_assignment_id', $ids)
            ->where('is_published', true)
            ->where('end_at', '>=', now())
            ->whereNotIn('id', DB::table('quiz_attempts')->where('student_id', $studentId)->whereNotNull('submitted_at')->select('quiz_id'))
            ->orderBy('start_at')
            ->get();

        $subjectNames = $assignments->mapWithKeys(fn ($ta) => [$ta->id => $ta->subject->name]);

        // Peringatan aktif dari admin: yang belum dibaca dan tingkat berat tampil lebih dulu.
        $warnings = StudentWarning::where('student_id', $studentId)
            ->whereNull('revoked_at')
            ->orderByRaw('CASE WHEN acknowledged_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('level')
            ->latest()
            ->get();

        // Ringkasan kehadiran periode berjalan (hanya sesi yang sudah ditutup guru).
        $attendance = AttendanceStats::forStudent((int) $studentId, $ids->map(fn ($v) => (int) $v)->all());

        return view('dashboards.siswa', compact('classroom', 'assignments', 'tasks', 'quizzes', 'subjectNames', 'warnings', 'attendance'));
    }
}
