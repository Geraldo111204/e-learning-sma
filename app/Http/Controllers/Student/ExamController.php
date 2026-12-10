<?php

namespace App\Http\Controllers\Student;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Support\QuizFinalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);
        $assignmentIds = $this->myAssignmentIds($user->id);

        $quizzes = Quiz::query()
            ->where('is_published', true)
            ->whereIn('teaching_assignment_id', $assignmentIds)
            ->orderBy('start_at')
            ->get();

        $attempts = QuizAttempt::where('student_id', $user->id)
            ->whereIn('quiz_id', $quizzes->pluck('id'))
            ->get()
            ->keyBy('quiz_id');

        // Percobaan yang waktunya sudah habis tapi belum dikirim ditutup otomatis.
        foreach ($quizzes as $quiz) {
            $attempt = $attempts->get($quiz->id);
            if ($attempt && ! $attempt->submitted_at && QuizFinalizer::isExpired($attempt, $quiz)) {
                QuizFinalizer::finalize($attempt, $quiz, []);
                $attempt->refresh();
            }
        }

        $labels = $this->assignmentLabels($assignmentIds);
        $now = now();

        $rows = $quizzes->map(function (Quiz $quiz) use ($attempts, $labels, $now) {
            $attempt = $attempts->get($quiz->id);

            if ($attempt && $attempt->submitted_at) {
                $state = 'done';
            } elseif ($attempt) {
                $state = 'in_progress';
            } elseif ($now->lt($quiz->start_at)) {
                $state = 'upcoming';
            } elseif ($now->gt($quiz->end_at)) {
                $state = 'closed';
            } else {
                $state = 'open';
            }

            return [
                'quiz' => $quiz,
                'attempt' => $attempt,
                'state' => $state,
                'label' => $labels[$quiz->teaching_assignment_id] ?? '-',
            ];
        });

        return view('assessment.student.index', ['rows' => $rows]);
    }

    public function start(Request $request, Quiz $quiz): RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();

        if (! $attempt) {
            $now = now();

            // Quiz periode arsip tidak boleh dimulai lagi.
            if (! in_array($quiz->teaching_assignment_id, $this->myAssignmentIds($user->id))) {
                return back()->withErrors(['quiz' => 'Quiz ini berasal dari periode yang sudah ditutup.']);
            }

            if ($now->lt($quiz->start_at) || $now->gt($quiz->end_at)) {
                return back()->withErrors(['quiz' => 'Quiz ini sedang tidak dibuka.']);
            }

            if (! $quiz->questions()->exists()) {
                return back()->withErrors(['quiz' => 'Quiz ini belum memiliki soal.']);
            }

            try {
                $attempt = QuizAttempt::create([
                    'quiz_id' => $quiz->id,
                    'student_id' => $user->id,
                    'started_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Klik ganda: percobaan sudah dibuat oleh permintaan pertama.
                $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->firstOrFail();
            }
        }

        return redirect()->route($attempt->submitted_at ? 'student.quizzes.result' : 'student.quizzes.take', $quiz);
    }

    public function take(Request $request, Quiz $quiz): View|RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();

        if (! $attempt) {
            return redirect()->route('student.quizzes.index')
                ->withErrors(['quiz' => 'Mulai quiz dari daftar quiz terlebih dahulu.']);
        }

        if ($attempt->submitted_at) {
            return redirect()->route('student.quizzes.result', $quiz);
        }

        if (QuizFinalizer::isExpired($attempt, $quiz)) {
            QuizFinalizer::finalize($attempt, $quiz, []);

            return redirect()->route('student.quizzes.result', $quiz)
                ->with('status', 'Waktu pengerjaan sudah habis.');
        }

        // Kunci jawaban (is_correct) sengaja tidak dikirim ke halaman siswa.
        $questions = $quiz->questions()
            ->orderBy('sort_order')
            ->with(['options' => fn ($query) => $query->select('id', 'question_id', 'option_text')->orderBy('id')])
            ->get();

        $remaining = max(0, QuizFinalizer::deadline($attempt, $quiz)->timestamp - now()->timestamp);

        return view('assessment.student.take', [
            'quiz' => $quiz,
            'questions' => $questions,
            'remaining' => $remaining,
        ]);
    }

    public function submit(Request $request, Quiz $quiz): RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();
        abort_unless($attempt, 404);

        if ($attempt->submitted_at) {
            return redirect()->route('student.quizzes.result', $quiz);
        }

        $validated = $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*' => ['integer'],
            'essays' => ['nullable', 'array'],
            'essays.*' => ['nullable', 'string', 'max:5000'],
        ]);

        $late = QuizFinalizer::isExpired($attempt, $quiz);
        QuizFinalizer::finalize(
            $attempt,
            $quiz,
            $late ? [] : ($validated['answers'] ?? []),
            $late ? [] : ($validated['essays'] ?? []),
        );

        return redirect()
            ->route('student.quizzes.result', $quiz)
            ->with('status', $late
                ? 'Waktu pengerjaan sudah habis, jawaban tidak dihitung.'
                : 'Jawaban terkirim.');
    }

    public function result(Request $request, Quiz $quiz): View|RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();
        abort_unless($attempt, 404);

        if (! $attempt->submitted_at && QuizFinalizer::isExpired($attempt, $quiz)) {
            QuizFinalizer::finalize($attempt, $quiz, []);
            $attempt->refresh();
        }

        if (! $attempt->submitted_at) {
            return redirect()->route('student.quizzes.take', $quiz);
        }

        return view('assessment.student.result', [
            'quiz' => $quiz,
            'attempt' => $attempt,
            'total' => $quiz->questions()->count(),
            'choiceTotal' => $quiz->questions()->where('type', 'pg')->count(),
            'correct' => $attempt->answers()->where('is_correct', true)->count(),
        ]);
    }
}
