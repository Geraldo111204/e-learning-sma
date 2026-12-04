<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuizController extends TeacherController
{
    public function index(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        $quizzes = Quiz::whereIn('teaching_assignment_id', $ids)
            ->withCount('questions')
            ->latest('start_at')
            ->get();

        return view('assessment.quizzes.index', [
            'quizzes' => $quizzes,
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function create(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        return view('assessment.quizzes.create', [
            'quiz' => new Quiz(['duration_minutes' => 60]),
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = $this->teachingAssignmentIds($request);
        $quiz = Quiz::create($this->validatedData($request, $ids));

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Ujian dibuat. Sekarang tambahkan soal.');
    }

    public function edit(Request $request, Quiz $quiz): View
    {
        $this->authorizeQuiz($request, $quiz);
        $ids = $this->teachingAssignmentIds($request);

        return view('assessment.quizzes.edit', [
            'quiz' => $quiz,
            'labels' => $this->assignmentLabels($ids),
            'questions' => $quiz->questions()
                ->orderBy('sort_order')
                ->with(['options' => fn ($query) => $query->orderBy('id')])
                ->get(),
        ]);
    }

    public function update(Request $request, Quiz $quiz): RedirectResponse
    {
        $this->authorizeQuiz($request, $quiz);
        $ids = $this->teachingAssignmentIds($request);
        $data = $this->validatedData($request, $ids);

        if ($data['is_published'] && ! $quiz->questions()->exists()) {
            return back()
                ->withInput()
                ->withErrors(['is_published' => 'Tambahkan minimal satu soal sebelum ujian dipublikasikan.']);
        }

        $quiz->update($data);

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Ujian diperbarui.');
    }

    public function destroy(Request $request, Quiz $quiz): RedirectResponse
    {
        $this->authorizeQuiz($request, $quiz);

        if (\App\Models\QuizAttempt::where('quiz_id', $quiz->id)->exists()) {
            return back()->withErrors(['quiz' => 'Ujian ini sudah dikerjakan siswa, jadi tidak bisa dihapus.']);
        }
        $quiz->delete();

        return redirect()
            ->route('teacher.quizzes.index')
            ->with('status', 'Ujian dihapus.');
    }

    private function validatedData(Request $request, array $ids): array
    {
        $data = $request->validate([
            'teaching_assignment_id' => ['required', Rule::in($ids)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
        ]);

        $data['is_published'] = $request->boolean('is_published');

        return $data;
    }
}