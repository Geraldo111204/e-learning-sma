<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function admin()
    {
        return view('dashboards.admin', [
            'teachers' => User::where('role', 'guru')->where('is_active', true)->count(),
            'students' => User::where('role', 'siswa')->where('is_active', true)->count(),
            'classes' => Classroom::count(),
            'subjects' => Subject::count(),
            'activeYear' => AcademicYear::where('is_active', true)->first(),
        ]);
    }

    public function guru(Request $request)
    {
        $teacherId = $request->user()->id;

        $classes = Classroom::whereHas('teachingAssignments', fn ($q) => $q->where('teacher_id', $teacherId))
            ->with([
                'academicYear',
                'teachingAssignments' => fn ($q) => $q->where('teacher_id', $teacherId)->with('subject'),
            ])
            ->withCount('students')
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $subjectCount = TeachingAssignment::where('teacher_id', $teacherId)->distinct('subject_id')->count('subject_id');

        return view('dashboards.guru', [
            'classes' => $classes,
            'subjectCount' => $subjectCount,
            'studentCount' => $classes->sum('students_count'),
        ]);
    }

    public function siswa(Request $request)
    {
        $studentId = $request->user()->id;

        $classroom = Classroom::whereHas('students', fn ($q) => $q->where('users.id', $studentId))
            ->with([
                'academicYear',
                'teachingAssignments' => fn ($q) => $q->with(['subject', 'teacher']),
            ])
            ->orderByDesc('academic_year_id')
            ->first();

        $assignments = $classroom
            ? $classroom->teachingAssignments->sortBy('subject.name')->values()
            : collect();

        return view('dashboards.siswa', compact('classroom', 'assignments'));
    }
}