<?php

namespace App\Support;

use App\Models\ExamScore;
use App\Models\GradingWeight;
use Illuminate\Support\Facades\DB;

/** Sumber tunggal perhitungan nilai, dipakai rekap guru dan halaman nilai siswa. */
class Gradebook
{
    public static function forAssignment(int $id): array
    {
        $weights = GradeCalculator::weights(GradingWeight::where('teaching_assignment_id', $id)->first());

        $students = DB::table('class_members as cm')
            ->join('users as u', 'u.id', '=', 'cm.student_id')
            ->join('teaching_assignments as ta', 'ta.class_id', '=', 'cm.class_id')
            ->where('ta.id', $id)
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        $quizzes = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->where('q.teaching_assignment_id', $id)
            ->where('q.is_published', true)
            ->whereNotNull('qa.score')
            ->orderBy('q.start_at')
            ->get(['qa.student_id', 'q.id as item_id', 'q.title', 'qa.score'])
            ->groupBy('student_id');

        $tasks = DB::table('submissions as s')
            ->join('assignments as a', 'a.id', '=', 's.assignment_id')
            ->where('a.teaching_assignment_id', $id)
            ->where('a.is_published', true)
            ->whereNotNull('s.score')
            ->orderBy('a.deadline_at')
            ->get(['s.student_id', 'a.id as item_id', 'a.title', 's.score'])
            ->groupBy('student_id');

        $exams = ExamScore::where('teaching_assignment_id', $id)->get()->keyBy('student_id');

        $rows = $students->map(function ($student) use ($quizzes, $tasks, $exams, $weights) {
            $mineQuiz = $quizzes->get($student->id, collect());
            $mineTask = $tasks->get($student->id, collect());
            $exam = $exams->get($student->id);

            $scores = [
                'assignment' => $mineTask->isEmpty() ? null : (float) $mineTask->avg(fn ($r) => (float) $r->score),
                'quiz' => $mineQuiz->isEmpty() ? null : (float) $mineQuiz->avg(fn ($r) => (float) $r->score),
                'uts' => $exam?->uts === null ? null : (float) $exam->uts,
                'uas' => $exam?->uas === null ? null : (float) $exam->uas,
            ];

            return [
                'id' => $student->id,
                'name' => $student->name,
                'scores' => $scores,
                'tasks' => $mineTask,
                'quizzes' => $mineQuiz,
                'final' => GradeCalculator::finalScore($scores, $weights),
            ];
        });

        return ['weights' => $weights, 'rows' => $rows];
    }
}
