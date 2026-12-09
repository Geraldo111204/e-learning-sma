<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use Illuminate\Http\Request;

class ClassroomController extends Controller
{
    public function index(Request $request)
    {
        $teacherId = $request->user()->id;

        $classes = Classroom::whereHas('teachingAssignments', fn ($q) => $q->where('teacher_id', $teacherId)->effective())
            ->with([
                'academicYear',
                'teachingAssignments' => fn ($q) => $q->where('teacher_id', $teacherId)->effective()->with('subject'),
            ])
            ->withCount('students')
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        return view('guru.classes.index', compact('classes'));
    }

    public function show(Request $request, Classroom $classroom)
    {
        $teacherId = $request->user()->id;

        $mine = $classroom->teachingAssignments()
            ->where('teacher_id', $teacherId)
            ->effective()
            ->with('subject')
            ->get();

        abort_if($mine->isEmpty(), 404);

        $classroom->load('academicYear');
        $students = $classroom->students()->orderBy('name')->get();

        return view('guru.classes.show', compact('classroom', 'mine', 'students'));
    }
}