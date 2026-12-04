<?php

namespace App\Http\Controllers\Student;

use App\Models\Assignment;
use App\Models\Submission;
use App\Models\User;
use App\Support\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AssignmentController extends StudentController
{
    private const MIMES = 'pdf,doc,docx,ppt,pptx,xls,xlsx,zip,jpg,jpeg,png,txt';
    private const MAX_KB = 10240;

    public function index(Request $request): View
    {
        $user = $this->student($request);
        $ids = $this->myAssignmentIds($user->id);

        $tasks = Assignment::where('is_published', true)
            ->whereIn('teaching_assignment_id', $ids)
            ->orderBy('deadline_at')
            ->get();

        $subs = Submission::where('student_id', $user->id)
            ->whereIn('assignment_id', $tasks->pluck('id'))
            ->get()
            ->keyBy('assignment_id');

        return view('student.assignments.index', [
            'tasks' => $tasks,
            'subs' => $subs,
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function show(Request $request, Assignment $assignment): View
    {
        $user = $this->authorizeTask($request, $assignment);

        $submission = Submission::where('assignment_id', $assignment->id)
            ->where('student_id', $user->id)
            ->first();

        $labels = $this->assignmentLabels([$assignment->teaching_assignment_id]);

        return view('student.assignments.show', [
            'assignment' => $assignment,
            'submission' => $submission,
            'label' => $labels[$assignment->teaching_assignment_id] ?? '-',
            'open' => now()->lte($assignment->deadline_at),
        ]);
    }

    public function submit(Request $request, Assignment $assignment): RedirectResponse
    {
        $user = $this->authorizeTask($request, $assignment);

        if (now()->gt($assignment->deadline_at)) {
            return back()->withErrors(['file' => 'Batas waktu pengumpulan sudah lewat.']);
        }

        $submission = Submission::where('assignment_id', $assignment->id)
            ->where('student_id', $user->id)
            ->first();

        if ($submission && $submission->graded_at) {
            return back()->withErrors(['file' => 'Tugas sudah dinilai, jawaban tidak bisa diubah.']);
        }

        $data = $request->validate([
            'file' => [$submission ? 'nullable' : 'required', 'file', 'mimes:' . self::MIMES, 'max:' . self::MAX_KB],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $path = $submission?->file_path;

        if ($request->hasFile('file')) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            $path = StoredFile::store($request->file('file'), 'submissions/' . $assignment->id);
        }

        Submission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $user->id],
            ['file_path' => $path, 'note' => $data['note'] ?? null, 'submitted_at' => now()]
        );

        return redirect()->route('student.assignments.show', $assignment)
            ->with('success', 'Tugas berhasil dikumpulkan.');
    }

    public function attachment(Request $request, Assignment $assignment)
    {
        $this->authorizeTask($request, $assignment);
        abort_unless($assignment->attachment_path && Storage::disk('local')->exists($assignment->attachment_path), 404);

        return Storage::disk('local')->download($assignment->attachment_path, StoredFile::name($assignment->attachment_path));
    }

    public function myFile(Request $request, Assignment $assignment)
    {
        $user = $this->authorizeTask($request, $assignment);

        $submission = Submission::where('assignment_id', $assignment->id)
            ->where('student_id', $user->id)
            ->firstOrFail();
        abort_unless(Storage::disk('local')->exists($submission->file_path), 404);

        return Storage::disk('local')->download($submission->file_path, StoredFile::name($submission->file_path));
    }

    /** Tugas harus dipublikasikan dan berada di kelas siswa ini. */
    private function authorizeTask(Request $request, Assignment $assignment): User
    {
        $user = $this->student($request);

        abort_unless($assignment->is_published, 404);
        abort_unless(
            in_array((int) $assignment->teaching_assignment_id, $this->myAssignmentIds($user->id)),
            403
        );

        return $user;
    }
}
