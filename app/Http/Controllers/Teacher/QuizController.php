<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Quiz;
use App\Models\QuizAttempt;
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
            'quiz' => new Quiz([
                'duration_minutes' => 60,
                'teaching_assignment_id' => (int) $request->query('ta'),
                'start_at' => now()->addDay()->setTime(7, 0),
                'end_at' => now()->addDays(3)->setTime(23, 59),
            ]),
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = $this->teachingAssignmentIds($request);
        // Quiz baru selalu draf: belum ada soal yang bisa dikerjakan.
        $quiz = Quiz::create(['is_published' => false] + $this->validatedData($request, $ids));

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Quiz dibuat. Sekarang tambahkan soal.');
    }

    public function edit(Request $request, Quiz $quiz): View|RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        $ids = $this->teachingAssignmentIds($request);

        return view('assessment.quizzes.edit', [
            'quiz' => $quiz,
            'locked' => QuizAttempt::where('quiz_id', $quiz->id)->exists(),
            'labels' => $this->assignmentLabels($ids),
            'questions' => $quiz->questions()
                ->orderBy('sort_order')
                ->with(['options' => fn ($query) => $query->orderBy('id')])
                ->get(),
        ]);
    }

    public function update(Request $request, Quiz $quiz): RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        $ids = $this->teachingAssignmentIds($request);
        $data = $this->validatedData($request, $ids);

        if ($data['is_published'] && ! $quiz->questions()->exists()) {
            return back()
                ->withInput()
                ->withErrors(['is_published' => 'Tambahkan minimal satu soal sebelum quiz dipublikasikan.']);
        }

        if ((int) $data['teaching_assignment_id'] !== (int) $quiz->teaching_assignment_id
            && QuizAttempt::where('quiz_id', $quiz->id)->exists()) {
            return back()->withErrors(['quiz' => 'Quiz yang sudah dikerjakan tidak bisa dipindah ke kelas lain.']);
        }

        $quiz->update($data);

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Quiz diperbarui.');
    }

    public function destroy(Request $request, Quiz $quiz): RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        if (QuizAttempt::where('quiz_id', $quiz->id)->exists()) {
            return back()->withErrors(['quiz' => 'Quiz ini sudah dikerjakan siswa, jadi tidak bisa dihapus.']);
        }
        $quiz->delete();

        return redirect()
            ->route('teacher.quizzes.index')
            ->with('status', 'Quiz dihapus.');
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
