<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Assignment;
use App\Models\Submission;
use App\Support\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssignmentController extends TeacherController
{
    private const MIMES = 'pdf,doc,docx,ppt,pptx,xls,xlsx,zip,jpg,jpeg,png,txt';
    private const MAX_KB = 10240;

    public function index(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        $tasks = Assignment::whereIn('teaching_assignment_id', $ids)
            ->withCount('submissions')
            ->orderByDesc('deadline_at')
            ->get();

        $sizes = DB::table('teaching_assignments as ta')
            ->join('class_members as cm', 'cm.class_id', '=', 'ta.class_id')
            ->whereIn('ta.id', $ids)
            ->groupBy('ta.id')
            ->selectRaw('ta.id as id, COUNT(*) as total')
            ->pluck('total', 'id');

        return view('teacher.assignments.index', [
            'tasks' => $tasks,
            'sizes' => $sizes,
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function create(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        return view('teacher.assignments.form', [
            'assignment' => new Assignment([
                'deadline_at' => now()->addWeek()->setTime(23, 59),
                'is_published' => true,
                'teaching_assignment_id' => (int) $request->query('ta'),
            ]),
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = $this->teachingAssignmentIds($request);

        $data = $request->validate(
            ['teaching_assignment_id' => ['required', Rule::in($ids)]] + $this->rules()
        );
        $data['is_published'] = $request->boolean('is_published');
        unset($data['attachment']);

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = StoredFile::store(
                $request->file('attachment'),
                'assignments/' . $data['teaching_assignment_id']
            );
        }

        $assignment = Assignment::create($data);

        return redirect()->route('teacher.assignments.show', $assignment)
            ->with('success', 'Tugas dibuat.');
    }

    public function show(Request $request, Assignment $assignment): View
    {
        $this->authorizeAssignment($request, $assignment);

        $classId = DB::table('teaching_assignments')
            ->where('id', $assignment->teaching_assignment_id)
            ->value('class_id');

        $rows = DB::table('class_members as cm')
            ->join('users as u', 'u.id', '=', 'cm.student_id')
            ->leftJoin('submissions as s', function ($join) use ($assignment) {
                $join->on('s.student_id', '=', 'u.id')->where('s.assignment_id', '=', $assignment->id);
            })
            ->where('cm.class_id', $classId)
            ->orderBy('u.name')
            ->get(['u.name', 's.id as submission_id', 's.submitted_at', 's.note', 's.file_path', 's.score', 's.feedback', 's.graded_at']);

        $labels = $this->assignmentLabels([$assignment->teaching_assignment_id]);

        return view('teacher.assignments.show', [
            'assignment' => $assignment,
            'label' => $labels[$assignment->teaching_assignment_id] ?? '-',
            'rows' => $rows,
            'stats' => [
                'students' => $rows->count(),
                'submitted' => $rows->whereNotNull('submission_id')->count(),
                'graded' => $rows->whereNotNull('graded_at')->count(),
            ],
        ]);
    }

    public function edit(Request $request, Assignment $assignment): View
    {
        $this->authorizeAssignment($request, $assignment);

        return view('teacher.assignments.form', [
            'assignment' => $assignment,
            'labels' => $this->assignmentLabels($this->teachingAssignmentIds($request)),
        ]);
    }

    public function update(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->authorizeAssignment($request, $assignment);

        $data = $request->validate($this->rules());
        $data['is_published'] = $request->boolean('is_published');
        unset($data['attachment']);

        if ($request->hasFile('attachment')) {
            if ($assignment->attachment_path) {
                Storage::disk('local')->delete($assignment->attachment_path);
            }
            $data['attachment_path'] = StoredFile::store(
                $request->file('attachment'),
                'assignments/' . $assignment->teaching_assignment_id
            );
        }

        $assignment->update($data);

        return redirect()->route('teacher.assignments.show', $assignment)
            ->with('success', 'Tugas diperbarui.');
    }

    public function destroy(Request $request, Assignment $assignment): RedirectResponse
    {
        $this->authorizeAssignment($request, $assignment);

        if ($assignment->submissions()->exists()) {
            return back()->with('error', 'Tugas sudah punya pengumpulan siswa, jadi tidak bisa dihapus. Ubah menjadi draf saja.');
        }

        if ($assignment->attachment_path) {
            Storage::disk('local')->delete($assignment->attachment_path);
        }
        $assignment->delete();

        return redirect()->route('teacher.assignments.index')->with('success', 'Tugas dihapus.');
    }

    public function attachment(Request $request, Assignment $assignment)
    {
        $this->authorizeAssignment($request, $assignment);
        abort_unless($assignment->attachment_path && Storage::disk('local')->exists($assignment->attachment_path), 404);

        return Storage::disk('local')->download($assignment->attachment_path, StoredFile::name($assignment->attachment_path));
    }

    public function grade(Request $request, Assignment $assignment, Submission $submission): RedirectResponse
    {
        $this->authorizeAssignment($request, $assignment);
        abort_unless((int) $submission->assignment_id === (int) $assignment->id, 404);

        $data = $request->validate([
            'score' => ['required', 'numeric', 'between:0,100'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $submission->update([
            'score' => $data['score'],
            'feedback' => $data['feedback'] ?? null,
            'graded_at' => now(),
        ]);

        return back()->with('success', 'Nilai disimpan.');
    }

    public function downloadSubmission(Request $request, Assignment $assignment, Submission $submission)
    {
        $this->authorizeAssignment($request, $assignment);
        abort_unless((int) $submission->assignment_id === (int) $assignment->id, 404);
        abort_unless(Storage::disk('local')->exists($submission->file_path), 404);

        return Storage::disk('local')->download($submission->file_path, StoredFile::name($submission->file_path));
    }

    private function authorizeAssignment(Request $request, Assignment $assignment): void
    {
        abort_unless(
            in_array((int) $assignment->teaching_assignment_id, $this->teachingAssignmentIds($request)),
            403
        );
    }

    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['required', 'string'],
            'deadline_at' => ['required', 'date'],
            'attachment' => ['nullable', 'file', 'mimes:' . self::MIMES, 'max:' . self::MAX_KB],
        ];
    }
}
