<?php

namespace App\Http\Controllers\Student;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\Notice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Siswa mengajukan koreksi atas catatan Alpa (sakit, izin, atau seharusnya hadir). */
class AttendanceRequestController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);
        $ids = $this->myAssignmentIds($user->id, false);
        $days = (int) config('attendance.request_days', 7);

        $eligible = $ids === [] ? collect() : DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->where('r.student_id', $user->id)
            ->where('r.status', 'A')
            ->whereNotNull('s.closed_at')
            ->whereIn('s.teaching_assignment_id', $ids)
            ->whereDate('s.meeting_date', '>=', now()->subDays($days)->toDateString())
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('attendance_requests as q')->whereColumn('q.attendance_record_id', 'r.id'))
            ->orderByDesc('s.meeting_date')
            ->get(['r.id', 's.teaching_assignment_id as ta_id', 's.meeting_number', 's.meeting_date', 's.topic']);

        $requests = AttendanceRequest::where('student_id', $user->id)
            ->with('record.session')
            ->latest()->get();

        return view('student.requests.index', [
            'eligible' => $eligible,
            'requests' => $requests,
            'labels' => $this->assignmentLabels($ids),
            'days' => $days,
        ]);
    }

    public function store(Request $request, AttendanceRecord $record): RedirectResponse
    {
        $user = $this->student($request);
        $session = $record->session;
        $days = (int) config('attendance.request_days', 7);

        abort_unless((int) $record->student_id === (int) $user->id, 403);
        abort_unless(in_array((int) $session->teaching_assignment_id, $this->myAssignmentIds($user->id, false), true), 403);

        if ($record->status !== 'A' || ! $session->is_closed) {
            return back()->with('error', 'Hanya catatan Alpa dari presensi yang sudah ditutup yang bisa diajukan.');
        }

        if ($session->meeting_date->lt(today()->subDays($days))) {
            return back()->with('error', "Batas pengajuan {$days} hari setelah pertemuan sudah lewat. Hubungi admin bila perlu.");
        }

        if (AttendanceRequest::where('attendance_record_id', $record->id)->exists()) {
            return back()->with('error', 'Catatan ini sudah pernah diajukan.');
        }

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(AttendanceRequest::TYPES))],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'file' => ['nullable', 'required_if:type,S', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ], [
            'type.required' => 'Pilih jenis pengajuan.',
            'reason.required' => 'Alasan wajib diisi.',
            'reason.min' => 'Jelaskan alasanmu dengan lebih lengkap (minimal 10 karakter).',
            'file.required_if' => 'Pengajuan sakit wajib melampirkan bukti (foto atau PDF).',
            'file.mimes' => 'Lampiran harus berupa JPG, PNG, atau PDF.',
            'file.max' => 'Ukuran lampiran maksimal 2 MB.',
        ]);

        $file = $request->file('file');

        $item = AttendanceRequest::create([
            'attendance_record_id' => $record->id,
            'student_id' => $user->id,
            'type' => $data['type'],
            'reason' => $data['reason'],
            'attachment_path' => $file?->store('presence-requests', 'local'),
            'attachment_name' => $file?->getClientOriginalName(),
        ]);

        $ta = $session->teachingAssignment()->with(['subject', 'classroom'])->first();

        Notice::send(
            (int) $ta->teacher_id, 'info',
            'Pengajuan presensi dari ' . $user->name,
            AttendanceRequest::TYPES[$item->type] . ' · ' . $ta->subject->name . ' ' . $ta->classroom->name
                . ' · pertemuan ' . $session->meeting_number . '. Mohon divalidasi.',
            '/teacher/attendance-requests', (int) $user->id, ['request_id' => $item->id]
        );

        return back()->with('success', 'Pengajuan dikirim. Menunggu validasi guru.');
    }

    public function file(Request $request, AttendanceRequest $attendanceRequest)
    {
        $user = $this->student($request);
        abort_unless((int) $attendanceRequest->student_id === (int) $user->id, 403);
        abort_unless($attendanceRequest->attachment_path && Storage::disk('local')->exists($attendanceRequest->attachment_path), 404);

        return Storage::disk('local')->download($attendanceRequest->attachment_path, $attendanceRequest->attachment_name);
    }
}
