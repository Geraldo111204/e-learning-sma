<?php

namespace App\Http\Controllers\Teacher;

use App\Models\GradingWeight;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RecapController extends TeacherController
{
    private const DEFAULT_ASSIGNMENT_WEIGHT = 40;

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
            $assignmentWeight = $weight ? (int) $weight->assignment_weight : self::DEFAULT_ASSIGNMENT_WEIGHT;
            $quizWeight = 100 - $assignmentWeight;

            $quizzes = Quiz::where('teaching_assignment_id', $id)
                ->where('is_published', true)
                ->orderBy('start_at')
                ->get(['id', 'title']);

            $students = DB::table('class_members as cm')
                ->join('users as u', 'u.id', '=', 'cm.student_id')
                ->where('cm.class_id', $classIds[$id] ?? 0)
                ->orderBy('u.name')
                ->get(['u.id', 'u.name']);

            $scoreMap = [];
            DB::table('quiz_attempts')
                ->whereIn('quiz_id', $quizzes->pluck('id'))
                ->whereNotNull('submitted_at')
                ->get(['quiz_id', 'student_id', 'score'])
                ->each(function ($attempt) use (&$scoreMap) {
                    $scoreMap[$attempt->student_id][$attempt->quiz_id] = (float) $attempt->score;
                });

            $rows = $students->map(function ($student) use ($quizzes, $scoreMap, $assignmentWeight, $quizWeight) {
                $scores = [];
                foreach ($quizzes as $quiz) {
                    $scores[$quiz->id] = $scoreMap[$student->id][$quiz->id] ?? null;
                }

                $done = collect($scores)->filter(fn ($score) => $score !== null);
                $quizAverage = $done->isEmpty() ? null : $done->avg();

                // TODO: isi dari tabel submissions (modul tugas Daniel) setelah tersedia di develop.
                $assignmentAverage = null;

                $final = ($assignmentAverage !== null && $quizAverage !== null)
                    ? round(($assignmentAverage * $assignmentWeight + $quizAverage * $quizWeight) / 100, 2)
                    : null;

                return [
                    'name' => $student->name,
                    'scores' => $scores,
                    'quiz_average' => $quizAverage,
                    'assignment_average' => $assignmentAverage,
                    'final' => $final,
                ];
            });

            $recaps[] = [
                'label' => $labels[$id] ?? '-',
                'quizzes' => $quizzes,
                'rows' => $rows,
                'weight' => [
                    'assignment' => $assignmentWeight,
                    'quiz' => $quizWeight,
                    'saved' => (bool) $weight,
                ],
            ];
        }

        return view('assessment.recap.index', ['recaps' => $recaps]);
    }
}