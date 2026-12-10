<?php

namespace App\Http\Controllers\Teacher;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\Notice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Guru memvalidasi pengajuan koreksi Alpa dari siswanya. */
class AttendanceRequestController extends TeacherController
{
    public function index(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request, false);

        $base = AttendanceRequest::with(['student', 'record.session.teachingAssignment.subject', 'record.session.teachingAssignment.classroom', 'decider'])
            ->whereHas('record.session', fn ($q) => $q->whereIn('teaching_assignment_id', $ids));

        return view('teacher.requests.index', [
            'pending' => (clone $base)->where('status', 'pending')->oldest()->get(),
            'history' => (clone $base)->where('status', '!=', 'pending')->latest('decided_at')->limit(30)->get(),
        ]);
    }

    public function approve(Request $request, AttendanceRequest $attendanceRequest): RedirectResponse
    {
        $this->authorizeRequest($request, $attendanceRequest);

        if ($attendanceRequest->status !== 'pending') {
            return back()->with('error', 'Pengajuan ini sudah diputuskan.');
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $teacher = $request->user();
        $changed = false;

        DB::transaction(function () use ($attendanceRequest, $teacher, $data, &$changed) {
            $record = AttendanceRecord::lockForUpdate()->find($attendanceRequest->attendance_record_id);

            // Catatan sudah diubah pihak lain (mis. admin): jangan menimpa.
            if (! $record || $record->status !== 'A') {
                return;
            }

            AttendanceCorrection::create([
                'attendance_record_id' => $record->id,
                'student_id' => $record->student_id,
                'old_status' => $record->status,
                'new_status' => $attendanceRequest->type,
                'reason' => 'Pengajuan siswa: ' . $attendanceRequest->reason,
                'approved_by_name' => $teacher->name,
                'approval_reference' => 'Pengajuan siswa #' . $attendanceRequest->id,
                'corrected_by' => $teacher->id,
            ]);

            $record->update([
                'status' => $attendanceRequest->type,
                'note' => 'Disetujui guru (pengajuan #' . $attendanceRequest->id . ')',
            ]);

            $attendanceRequest->update([
                'status' => 'approved', 'decided_by' => $teacher->id, 'decided_at' => now(),
                'decision_note' => $data['note'] ?? null,
            ]);

            $changed = true;
        });

        if (! $changed) {
            return back()->with('error', 'Catatan presensi siswa sudah berubah, pengajuan tidak bisa disetujui. Periksa di halaman presensi.');
        }

        $this->notifyStudent($attendanceRequest, 'disetujui', $data['note'] ?? null);

        return back()->with('success', 'Pengajuan disetujui. Status presensi siswa sudah diperbarui.');
    }

    public function reject(Request $request, AttendanceRequest $attendanceRequest): RedirectResponse
    {
        $this->authorizeRequest($request, $attendanceRequest);

        if ($attendanceRequest->status !== 'pending') {
            return back()->with('error', 'Pengajuan ini sudah diputuskan.');
        }

        $data = $request->validate(
            ['note' => ['required', 'string', 'min:3', 'max:500']],
            ['note.required' => 'Tulis alasan penolakan supaya siswa tahu.', 'note.min' => 'Alasan penolakan terlalu singkat.']
        );

        $attendanceRequest->update([
            'status' => 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $data['note'],
        ]);

        $this->notifyStudent($attendanceRequest, 'ditolak', $data['note']);

        return back()->with('success', 'Pengajuan ditolak. Siswa menerima alasannya.');
    }

    public function file(Request $request, AttendanceRequest $attendanceRequest)
    {
        $this->authorizeRequest($request, $attendanceRequest);
        abort_unless($attendanceRequest->attachment_path && Storage::disk('local')->exists($attendanceRequest->attachment_path), 404);

        return Storage::disk('local')->download($attendanceRequest->attachment_path, $attendanceRequest->attachment_name);
    }

    /** Pengajuan harus berasal dari mapel yang diajar guru ini. */
    private function authorizeRequest(Request $request, AttendanceRequest $item): void
    {
        $taId = (int) $item->record->session->teaching_assignment_id;

        abort_unless(in_array($taId, $this->teachingAssignmentIds($request, false), true), 403);
    }

    private function notifyStudent(AttendanceRequest $item, string $verdict, ?string $note): void
    {
        $session = $item->record->session()->with('teachingAssignment.subject')->first();

        Notice::send(
            (int) $item->student_id, 'info',
            'Pengajuan presensimu ' . $verdict,
            $session->teachingAssignment->subject->name . ' · pertemuan ' . $session->meeting_number . ($note ? '. Catatan guru: ' . $note : '.'),
            '/student/attendance-requests', null, ['request_id' => $item->id]
        );
    }
}
