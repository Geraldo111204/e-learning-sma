<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Assignment;
use App\Models\GradingWeight;
use App\Models\Quiz;
use App\Support\GradeCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RecapController extends TeacherController
{
    public function index(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);
        $labels = $this->assignmentLabels($ids);

        $weights = GradingWeight::whereIn('teaching_assignment_id', $ids)
            ->get()
            ->keyBy('teaching_assignment_id');

        $classIds = DB::table('teaching_assignments')->whereIn('id', $ids)->pluck('class_id', 'id');

        $recaps = [];

        foreach ($ids as $id) {
            $weight = $weights->get($id);
            $assignmentWeight = $weight
                ? (int) $weight->assignment_weight
                : GradeCalculator::DEFAULT_ASSIGNMENT_WEIGHT;

            $quizzes = Quiz::where('teaching_assignment_id', $id)
                ->where('is_published', true)
                ->orderBy('start_at')
                ->get(['id', 'title']);

            $tasks = Assignment::where('teaching_assignment_id', $id)
                ->where('is_published', true)
                ->get(['id']);

            $students = DB::table('class_members as cm')
                ->join('users as u', 'u.id', '=', 'cm.student_id')
                ->where('cm.class_id', $classIds[$id] ?? 0)
                ->orderBy('u.name')
                ->get(['u.id', 'u.name']);

            $quizMap = [];
            DB::table('quiz_attempts')
                ->whereIn('quiz_id', $quizzes->pluck('id'))
                ->whereNotNull('submitted_at')
                ->get(['quiz_id', 'student_id', 'score'])
                ->each(function ($attempt) use (&$quizMap) {
                    $quizMap[$attempt->student_id][$attempt->quiz_id] = (float) $attempt->score;
                });

            $taskMap = [];
            DB::table('submissions')
                ->whereIn('assignment_id', $tasks->pluck('id'))
                ->whereNotNull('score')
                ->get(['student_id', 'score'])
                ->each(function ($submission) use (&$taskMap) {
                    $taskMap[$submission->student_id][] = (float) $submission->score;
                });

            $rows = $students->map(function ($student) use ($quizzes, $quizMap, $taskMap, $assignmentWeight) {
                $scores = [];
                foreach ($quizzes as $quiz) {
                    $scores[$quiz->id] = $quizMap[$student->id][$quiz->id] ?? null;
                }

                $done = collect($scores)->filter(fn ($score) => $score !== null);
                $quizAverage = $done->isEmpty() ? null : (float) $done->avg();

                $mine = $taskMap[$student->id] ?? [];
                $assignmentAverage = $mine === [] ? null : array_sum($mine) / count($mine);

                return [
                    'name' => $student->name,
                    'scores' => $scores,
                    'quiz_average' => $quizAverage,
                    'assignment_average' => $assignmentAverage,
                    'final' => GradeCalculator::finalScore($assignmentAverage, $quizAverage, $assignmentWeight),
                ];
            });

            $recaps[] = [
                'label' => $labels[$id] ?? '-',
                'quizzes' => $quizzes,
                'rows' => $rows,
                'weight' => [
                    'assignment' => $assignmentWeight,
                    'quiz' => 100 - $assignmentWeight,
                    'saved' => (bool) $weight,
                ],
            ];
        }

        return view('assessment.recap.index', ['recaps' => $recaps]);
    }
}
