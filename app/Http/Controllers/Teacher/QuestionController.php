<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuestionController extends TeacherController
{
    public function store(Request $request, Quiz $quiz): RedirectResponse
    {
        $this->authorizeQuiz($request, $quiz);
        $data = $this->validatedData($request);

        DB::transaction(function () use ($quiz, $data) {
            $question = $quiz->questions()->create([
                'question_text' => $data['question_text'],
                'sort_order' => ((int) $quiz->questions()->max('sort_order')) + 1,
            ]);

            foreach ($data['options'] as $index => $text) {
                $question->options()->create([
                    'option_text' => $text,
                    'is_correct' => $index === (int) $data['correct'],
                ]);
            }
        });

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Soal ditambahkan.');
    }

    public function edit(Request $request, Quiz $quiz, Question $question): View
    {
        $this->authorizeQuestion($request, $quiz, $question);

        $question->load(['options' => fn ($query) => $query->orderBy('id')]);

        return view('assessment.questions.edit', [
            'quiz' => $quiz,
            'question' => $question,
        ]);
    }

    public function update(Request $request, Quiz $quiz, Question $question): RedirectResponse
    {
        $this->authorizeQuestion($request, $quiz, $question);
        $data = $this->validatedData($request);

        DB::transaction(function () use ($question, $data) {
            $question->update(['question_text' => $data['question_text']]);

            // Pilihan diperbarui di tempat (bukan dihapus lalu dibuat ulang), supaya
            // jawaban siswa di minggu 3 yang merujuk ke pilihan ini tidak rusak.
            $options = $question->options()->orderBy('id')->get()->values();
            foreach ($options as $index => $option) {
                $option->update([
                    'option_text' => $data['options'][$index] ?? $option->option_text,
                    'is_correct' => $index === (int) $data['correct'],
                ]);
            }
        });

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Soal diperbarui.');
    }

    public function destroy(Request $request, Quiz $quiz, Question $question): RedirectResponse
    {
        $this->authorizeQuestion($request, $quiz, $question);

        if (\App\Models\QuizAttempt::where('quiz_id', $quiz->id)->exists()) {
            return back()->withErrors(['question' => 'Soal tidak bisa dihapus karena ujian sudah dikerjakan siswa.']);
        }
        $question->delete();

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Soal dihapus.');
    }

    /** Ujian harus milik guru yang login, dan soal harus bagian dari ujian itu. */
    private function authorizeQuestion(Request $request, Quiz $quiz, Question $question): void
    {
        $this->authorizeQuiz($request, $quiz);
        abort_unless($question->quiz_id === $quiz->id, 404);
    }

    private function validatedData(Request $request): array
    {
        return $request->validate([
            'question_text' => ['required', 'string'],
            'options' => ['required', 'array', 'size:4'],
            'options.*' => ['required', 'string', 'max:255'],
            'correct' => ['required', 'integer', 'in:0,1,2,3'],
        ]);
    }
}