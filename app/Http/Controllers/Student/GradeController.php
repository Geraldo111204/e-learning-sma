<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GradeController extends Controller
{
    public function index(Request $request): View
    {
        $rows = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->join('teaching_assignments as ta', 'ta.id', '=', 'q.teaching_assignment_id')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->where('qa.student_id', $request->user()->id)
            ->whereNotNull('qa.submitted_at')
            ->orderBy('s.name')
            ->orderBy('qa.submitted_at')
            ->get(['s.name as subject', 'q.id as quiz_id', 'q.title', 'qa.score', 'qa.submitted_at']);

        $subjects = $rows->groupBy('subject')->map(fn ($items, $name) => [
            'name' => $name,
            'items' => $items,
            'average' => $items->avg(fn ($item) => (float) $item->score),
        ]);

        return view('assessment.student.grades', ['subjects' => $subjects]);
    }
}