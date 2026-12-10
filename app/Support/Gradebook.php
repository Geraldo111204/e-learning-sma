<?php

namespace App\Support;

use App\Models\ExamScore;
use App\Models\GradingWeight;
use Illuminate\Support\Facades\DB;

/** Sumber tunggal perhitungan nilai, dipakai rekap guru, ekspor, cetak, dan halaman nilai siswa. */
class Gradebook
{
    public static function forAssignment(int $id): array
    {
        $saved = GradingWeight::where('teaching_assignment_id', $id)->first();
        $weights = GradeCalculator::weights($saved);
        $zeroMissing = GradeCalculator::countsMissingAsZero($saved);

        $kkm = (int) (DB::table('teaching_assignments as ta')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->where('ta.id', $id)
            ->value('s.kkm') ?? GradeCalculator::DEFAULT_KKM);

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

        // Bahan "hitung 0": tugas yang batasnya lewat dan quiz yang sudah ditutup.
        $closedTasks = collect();
        $closedQuizzes = collect();
        $submitted = collect();
        $attempted = collect();

        if ($zeroMissing) {
            $closedTasks = DB::table('assignments')
                ->where('teaching_assignment_id', $id)
                ->where('is_published', true)
                ->where('deadline_at', '<', now())
                ->orderBy('deadline_at')
                ->get(['id', 'title']);

            $closedQuizzes = DB::table('quizzes')
                ->where('teaching_assignment_id', $id)
                ->where('is_published', true)
                ->where('end_at', '<', now())
                ->orderBy('start_at')
                ->get(['id', 'title']);

            $submitted = DB::table('submissions as s')
                ->join('assignments as a', 'a.id', '=', 's.assignment_id')
                ->where('a.teaching_assignment_id', $id)
                ->get(['s.student_id', 's.assignment_id'])
                ->groupBy('student_id')
                ->map(fn ($rows) => $rows->pluck('assignment_id')->map(fn ($v) => (int) $v)->all());

            $attempted = DB::table('quiz_attempts as qa')
                ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
                ->where('q.teaching_assignment_id', $id)
                ->get(['qa.student_id', 'qa.quiz_id'])
                ->groupBy('student_id')
                ->map(fn ($rows) => $rows->pluck('quiz_id')->map(fn ($v) => (int) $v)->all());
        }

        $rows = $students->map(function ($student) use ($quizzes, $tasks, $exams, $weights, $kkm, $zeroMissing, $closedTasks, $closedQuizzes, $submitted, $attempted) {
            $mineQuiz = $quizzes->get($student->id, collect());
            $mineTask = $tasks->get($student->id, collect());
            $exam = $exams->get($student->id);

            if ($zeroMissing) {
                $doneTasks = $submitted->get($student->id, []);
                $extraTasks = $closedTasks
                    ->reject(fn ($t) => in_array((int) $t->id, $doneTasks, true))
                    ->map(fn ($t) => (object) ['student_id' => $student->id, 'item_id' => $t->id, 'title' => $t->title, 'score' => 0, 'missing' => true]);
                $mineTask = $mineTask->concat($extraTasks)->values();

                $doneQuizzes = $attempted->get($student->id, []);
                $extraQuizzes = $closedQuizzes
                    ->reject(fn ($q) => in_array((int) $q->id, $doneQuizzes, true))
                    ->map(fn ($q) => (object) ['student_id' => $student->id, 'item_id' => $q->id, 'title' => $q->title, 'score' => 0, 'missing' => true]);
                $mineQuiz = $mineQuiz->concat($extraQuizzes)->values();
            }

            $scores = [
                'assignment' => $mineTask->isEmpty() ? null : (float) $mineTask->avg(fn ($r) => (float) $r->score),
                'quiz' => $mineQuiz->isEmpty() ? null : (float) $mineQuiz->avg(fn ($r) => (float) $r->score),
                'uts' => $exam?->uts === null ? null : (float) $exam->uts,
                'uas' => $exam?->uas === null ? null : (float) $exam->uas,
            ];

            $summary = GradeCalculator::summary($scores, $weights);

            return [
                'id' => $student->id,
                'name' => $student->name,
                'scores' => $scores,
                'tasks' => $mineTask,
                'quizzes' => $mineQuiz,
                'final' => $summary['final'],
                'complete' => $summary['complete'],
                'predicate' => GradeCalculator::predicate($summary['final'], $kkm),
                'below_kkm' => $summary['final'] !== null && $summary['final'] < $kkm,
            ];
        });

        return ['weights' => $weights, 'kkm' => $kkm, 'zero_missing' => $zeroMissing, 'rows' => $rows];
    }
}
