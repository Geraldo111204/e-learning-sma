<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuestionController extends TeacherController
{
    private const LOCKED = 'Soal terkunci karena quiz sudah dikerjakan siswa, supaya nilai yang sudah keluar tetap adil.';

    public function store(Request $request, Quiz $quiz): RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return back()->withErrors(['question' => self::LOCKED]);
        }

        $data = $this->validatedData($request);

        DB::transaction(function () use ($quiz, $data) {
            $question = $quiz->questions()->create([
                'question_text' => $data['question_text'],
                'type' => $data['type'],
                'sort_order' => ((int) $quiz->questions()->max('sort_order')) + 1,
            ]);

            if ($data['type'] === 'pg') {
                foreach ($data['options'] as $index => $text) {
                    $question->options()->create([
                        'option_text' => $text,
                        'is_correct' => $index === (int) $data['correct'],
                    ]);
                }
            }
        });

        return redirect()->route('teacher.quizzes.edit', $quiz)->with('status', 'Soal ditambahkan.');
    }

    public function edit(Request $request, Quiz $quiz, Question $question): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz, $question)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return redirect()->route('teacher.quizzes.edit', $quiz)->withErrors(['question' => self::LOCKED]);
        }

        $question->load(['options' => fn ($query) => $query->orderBy('id')]);

        return view('assessment.questions.edit', ['quiz' => $quiz, 'question' => $question]);
    }

    public function update(Request $request, Quiz $quiz, Question $question): RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz, $question)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return redirect()->route('teacher.quizzes.edit', $quiz)->withErrors(['question' => self::LOCKED]);
        }

        // Jenis soal tidak bisa diganti; hapus lalu buat baru bila perlu.
        $request->merge(['type' => $question->type]);
        $data = $this->validatedData($request);

        DB::transaction(function () use ($question, $data) {
            $question->update(['question_text' => $data['question_text']]);

            if ($data['type'] === 'pg') {
                foreach ($question->options()->orderBy('id')->get()->values() as $index => $option) {
                    $option->update([
                        'option_text' => $data['options'][$index] ?? $option->option_text,
                        'is_correct' => $index === (int) $data['correct'],
                    ]);
                }
            }
        });

        return redirect()->route('teacher.quizzes.edit', $quiz)->with('status', 'Soal diperbarui.');
    }

    public function destroy(Request $request, Quiz $quiz, Question $question): RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz, $question)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return back()->withErrors(['question' => self::LOCKED]);
        }

        $question->delete();

        if ($quiz->is_published && ! $quiz->questions()->exists()) {
            $quiz->update(['is_published' => false]);
        }

        return redirect()->route('teacher.quizzes.edit', $quiz)->with('status', 'Soal dihapus.');
    }

    private function locked(Quiz $quiz): bool
    {
        return QuizAttempt::where('quiz_id', $quiz->id)->exists();
    }

    /**
     * Quiz harus milik guru yang login dan berada di periode berjalan,
     * serta soal harus bagian dari quiz itu. Mengembalikan redirect bila periodenya arsip.
     */
    private function guard(Request $request, Quiz $quiz, ?Question $question = null): ?RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        abort_if($question && (int) $question->quiz_id !== (int) $quiz->id, 404);

        return null;
    }

    private function validatedData(Request $request): array
    {
        $request->mergeIfMissing(['type' => 'pg']);

        $rules = [
            'type' => ['required', 'in:pg,essay'],
            'question_text' => ['required', 'string'],
        ];

        if ($request->input('type') === 'pg') {
            $rules += [
                'options' => ['required', 'array', 'size:4'],
                'options.*' => ['required', 'string', 'max:255'],
                'correct' => ['required', 'integer', 'in:0,1,2,3'],
            ];
        }

        return $request->validate($rules, [
            'question_text.required' => 'Teks soal wajib diisi.',
            'options.*.required' => 'Keempat pilihan jawaban wajib diisi.',
            'correct.required' => 'Tandai satu jawaban yang benar.',
        ]);
    }
}
