<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use Illuminate\Http\Request;

class ClassroomController extends Controller
{
    public function index(Request $request)
    {
        $studentId = $request->user()->id;

        $classes = Classroom::whereHas('students', fn ($q) => $q->where('users.id', $studentId))
            ->with('academicYear')
            ->withCount('students')
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        return view('siswa.classes.index', compact('classes'));
    }

    public function show(Request $request, Classroom $classroom)
    {
        $studentId = $request->user()->id;

        abort_unless(
            $classroom->students()->where('users.id', $studentId)->exists(),
            404
        );

        $classroom->load('academicYear');
        $assignments = $classroom->teachingAssignments()
            ->effective()
            ->with(['subject', 'teacher'])
            ->get()
            ->sortBy('subject.name')
            ->values();
        $classmates = $classroom->students()->orderBy('name')->get();

        return view('siswa.classes.show', compact('classroom', 'assignments', 'classmates', 'studentId'));
    }
}