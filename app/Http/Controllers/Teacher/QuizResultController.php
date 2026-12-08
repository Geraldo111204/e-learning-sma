<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuizResultController extends TeacherController
{
    public function show(Request $request, Quiz $quiz): View
    {
        $this->authorizeQuiz($request, $quiz);

        $classId = DB::table('teaching_assignments')
            ->where('id', $quiz->teaching_assignment_id)
            ->value('class_id');

        // Semua siswa di kelas ini, termasuk yang belum mengerjakan.
        $rows = DB::table('class_members as cm')
            ->join('users as u', 'u.id', '=', 'cm.student_id')
            ->leftJoin('quiz_attempts as qa', function ($join) use ($quiz) {
                $join->on('qa.student_id', '=', 'u.id')->where('qa.quiz_id', '=', $quiz->id);
            })
            ->where('cm.class_id', $classId)
            ->orderBy('u.name')
            ->get(['u.id as student_id', 'u.name', 'qa.started_at', 'qa.submitted_at', 'qa.score']);

        $scores = $rows->whereNotNull('submitted_at')->pluck('score')->map(fn ($score) => (float) $score);

        return view('assessment.quizzes.results', [
            'quiz' => $quiz,
            'label' => $this->assignmentLabels([$quiz->teaching_assignment_id])[$quiz->teaching_assignment_id] ?? '-',
            'rows' => $rows,
            'stats' => [
                'students' => $rows->count(),
                'finished' => $scores->count(),
                'average' => $scores->isEmpty() ? null : $scores->avg(),
                'highest' => $scores->isEmpty() ? null : $scores->max(),
                'lowest' => $scores->isEmpty() ? null : $scores->min(),
            ],
        ]);
    }
}