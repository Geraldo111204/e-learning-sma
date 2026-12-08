<?php

namespace App\Http\Controllers\Student;

use App\Models\GradingWeight;
use App\Support\GradeCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GradeController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);
        $ids = $this->myAssignmentIds($user->id);
        $labels = $this->assignmentLabels($ids);

        $weights = GradingWeight::whereIn('teaching_assignment_id', $ids)
            ->get()
            ->keyBy('teaching_assignment_id');

        $quizRows = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->where('qa.student_id', $user->id)
            ->whereNotNull('qa.submitted_at')
            ->whereIn('q.teaching_assignment_id', $ids)
            ->orderBy('qa.submitted_at')
            ->get(['q.teaching_assignment_id as ta_id', 'q.id as quiz_id', 'q.title', 'qa.score', 'qa.submitted_at'])
            ->groupBy('ta_id');

        $taskRows = DB::table('submissions as s')
            ->join('assignments as a', 'a.id', '=', 's.assignment_id')
            ->where('s.student_id', $user->id)
            ->where('a.is_published', true)
            ->whereNotNull('s.score')
            ->whereIn('a.teaching_assignment_id', $ids)
            ->orderBy('s.graded_at')
            ->get(['a.teaching_assignment_id as ta_id', 'a.id as assignment_id', 'a.title', 's.score', 's.graded_at'])
            ->groupBy('ta_id');

        $subjects = [];

        foreach ($ids as $id) {
            $quizzes = $quizRows->get($id, collect());
            $tasks = $taskRows->get($id, collect());

            $weight = $weights->get($id);
            $assignmentWeight = $weight
                ? (int) $weight->assignment_weight
                : GradeCalculator::DEFAULT_ASSIGNMENT_WEIGHT;

            $quizAverage = $quizzes->isEmpty() ? null : (float) $quizzes->avg(fn ($r) => (float) $r->score);
            $taskAverage = $tasks->isEmpty() ? null : (float) $tasks->avg(fn ($r) => (float) $r->score);

            $subjects[] = [
                'label' => $labels[$id] ?? '-',
                'quizzes' => $quizzes,
                'tasks' => $tasks,
                'quiz_average' => $quizAverage,
                'assignment_average' => $taskAverage,
                'weight' => ['assignment' => $assignmentWeight, 'quiz' => 100 - $assignmentWeight],
                'final' => GradeCalculator::finalScore($taskAverage, $quizAverage, $assignmentWeight),
            ];
        }

        return view('assessment.student.grades', ['subjects' => $subjects]);
    }
}
