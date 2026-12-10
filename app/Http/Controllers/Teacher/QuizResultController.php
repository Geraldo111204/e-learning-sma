<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Support\QuizScore;
use Illuminate\Http\RedirectResponse;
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
            ->get(['u.id as student_id', 'u.name', 'qa.id as attempt_id', 'qa.started_at', 'qa.submitted_at', 'qa.score']);

        $scores = $rows->whereNotNull('score')->pluck('score')->map(fn ($score) => (float) $score);

        return view('assessment.quizzes.results', [
            'quiz' => $quiz,
            'label' => $this->assignmentLabels([$quiz->teaching_assignment_id])[$quiz->teaching_assignment_id] ?? '-',
            'rows' => $rows,
            'hasEssay' => $quiz->questions()->where('type', 'essay')->exists(),
            'stats' => [
                'students' => $rows->count(),
                'finished' => $rows->whereNotNull('submitted_at')->count(),
                'average' => $scores->isEmpty() ? null : $scores->avg(),
                'highest' => $scores->isEmpty() ? null : $scores->max(),
                'lowest' => $scores->isEmpty() ? null : $scores->min(),
            ],
        ]);
    }

    public function review(Request $request, Quiz $quiz, QuizAttempt $attempt): View
    {
        $this->authorizeAttempt($request, $quiz, $attempt);

        return view('assessment.quizzes.review', [
            'quiz' => $quiz,
            'attempt' => $attempt->load('student'),
            'questions' => $quiz->questions()->where('type', 'essay')->orderBy('sort_order')->get(),
            'answers' => $attempt->answers()->get()->keyBy('question_id'),
        ]);
    }

    public function grade(Request $request, Quiz $quiz, QuizAttempt $attempt): RedirectResponse
    {
        $this->authorizeAttempt($request, $quiz, $attempt);

        $data = $request->validate(
            ['scores' => ['nullable', 'array'], 'scores.*' => ['nullable', 'numeric', 'between:0,100']],
            ['scores.*.numeric' => 'Nilai essay harus berupa angka.', 'scores.*.between' => 'Nilai harus 0 sampai 100.']
        );

        $scores = $data['scores'] ?? [];

        // Hanya essay yang benar-benar dijawab siswa yang wajib dinilai.
        $answers = $attempt->answers()->whereNotNull('essay_text')->get();

        if ($answers->contains(fn ($answer) => ($scores[$answer->id] ?? null) === null)) {
            return back()->withInput()
                ->withErrors(['scores' => 'Semua jawaban essay yang diisi siswa harus diberi nilai.']);
        }

        DB::transaction(function () use ($attempt, $answers, $scores) {
            foreach ($answers as $answer) {
                $answer->update(['essay_score' => $scores[$answer->id]]);
            }
            QuizScore::refresh($attempt);
        });

        return redirect()->route('teacher.quizzes.results', $quiz)->with('status', 'Nilai essay disimpan.');
    }

    private function authorizeAttempt(Request $request, Quiz $quiz, QuizAttempt $attempt): void
    {
        $this->authorizeQuiz($request, $quiz);
        abort_unless((int) $attempt->quiz_id === (int) $quiz->id && $attempt->submitted_at, 404);
    }
}
