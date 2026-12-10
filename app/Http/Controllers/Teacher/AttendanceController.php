<?php

namespace App\Http\Controllers\Teacher;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\TeachingAssignment;
use App\Support\AttendanceStats;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends TeacherController
{
    public function index(Request $request): View
    {
        [$periods, $period, $running, $labels, $selected] = $this->context($request);

        $sessions = collect();
        $next = 1;

        if ($selected) {
            $sessions = AttendanceSession::where('teaching_assignment_id', $selected)
                ->withCount([
                    'records as h_count' => fn ($q) => $q->where('status', 'H'),
                    'records as s_count' => fn ($q) => $q->where('status', 'S'),
                    'records as i_count' => fn ($q) => $q->where('status', 'I'),
                    'records as a_count' => fn ($q) => $q->where('status', 'A'),
                ])
                ->orderByDesc('meeting_number')
                ->get();

            $next = min(60, ((int) $sessions->max('meeting_number')) + 1);
        }

        return view('teacher.attendance.index', compact('periods', 'period', 'running', 'labels', 'selected', 'sessions', 'next'));
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = $this->teachingAssignmentIds($request);

        $data = $request->validate([
            'teaching_assignment_id' => ['required', Rule::in($ids)],
            'meeting_number' => [
                'required', 'integer', 'between:1,60',
                Rule::unique('attendance_sessions', 'meeting_number')
                    ->where('teaching_assignment_id', $request->input('teaching_assignment_id')),
            ],
            'meeting_date' => ['required', 'date'],
            'topic' => ['nullable', 'string', 'max:255'],
        ], [
            'teaching_assignment_id.in' => 'Mapel dan kelas tidak valid atau periodenya sudah arsip.',
            'meeting_number.unique' => 'Pertemuan ini sudah punya sesi absensi.',
            'meeting_number.between' => 'Nomor pertemuan harus 1 sampai 60.',
            'meeting_date.required' => 'Tanggal pertemuan wajib diisi.',
        ]);

        $session = AttendanceSession::create($data);

        return redirect()->route('teacher.attendance.show', $session)
            ->with('success', 'Sesi absensi dibuat. Isi kehadiran siswa lalu tutup absensi.');
    }

    public function show(Request $request, AttendanceSession $session): View
    {
        $this->authorizeSession($request, $session);

        $ta = $session->teachingAssignment()->with(['subject', 'classroom'])->firstOrFail();

        return view('teacher.attendance.show', [
            'session' => $session,
            'ta' => $ta,
            'label' => $ta->subject->name . ' - ' . $ta->classroom->name,
            'members' => AttendanceStats::members((int) $ta->class_id),
            'records' => $session->records()->withCount('corrections')->get()->keyBy('student_id'),
            'editable' => ! $session->is_closed && $this->isCurrent($request, $session),
        ]);
    }

    public function save(Request $request, AttendanceSession $session): RedirectResponse
    {
        if ($redirect = $this->guardEditable($request, $session)) {
            return $redirect;
        }

        $data = $request->validate([
            'meeting_date' => ['nullable', 'date'],
            'topic' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'array'],
            'status.*' => ['in:H,S,I,A'],
            'note' => ['nullable', 'array'],
            'note.*' => ['nullable', 'string', 'max:255'],
        ], [
            'status.*.in' => 'Status kehadiran harus H, S, I, atau A.',
            'note.*.max' => 'Catatan maksimal 255 karakter.',
        ]);

        $ta = $session->teachingAssignment;
        $members = AttendanceStats::members((int) $ta->class_id)->where('is_active', true);
        $existing = $session->records()->get()->keyBy('student_id');
        $userId = (int) $request->user()->id;

        DB::transaction(function () use ($session, $members, $existing, $data, $request, $userId) {
            foreach ($members as $member) {
                $old = $existing->get($member->id);

                AttendanceRecord::updateOrCreate(
                    ['attendance_session_id' => $session->id, 'student_id' => $member->id],
                    [
                        'status' => $data['status'][$member->id] ?? $old?->status ?? 'H',
                        'note' => ($data['note'][$member->id] ?? $old?->note) ?: null,
                        'recorded_by' => $userId,
                    ]
                );
            }

            $changes = [];
            if (! empty($data['meeting_date'])) {
                $changes['meeting_date'] = $data['meeting_date'];
            }
            if ($request->has('topic')) {
                $changes['topic'] = $data['topic'] ?? null;
            }
            if ($changes) {
                $session->update($changes);
            }
        });

        return redirect()->route('teacher.attendance.show', $session)
            ->with('success', 'Absensi disimpan. Tutup absensi bila sudah final.');
    }

    public function close(Request $request, AttendanceSession $session): RedirectResponse
    {
        if ($redirect = $this->guardEditable($request, $session)) {
            return $redirect;
        }

        $members = AttendanceStats::members((int) $session->teachingAssignment->class_id)->where('is_active', true);

        if ($members->isEmpty()) {
            return back()->with('error', 'Kelas ini belum punya siswa aktif.');
        }

        $recorded = array_map('intval', $session->records()->pluck('student_id')->all());

        if ($members->contains(fn ($member) => ! in_array((int) $member->id, $recorded, true))) {
            return back()->with('error', 'Simpan absensi dulu supaya semua siswa tercatat, baru tutup.');
        }

        $session->update(['closed_at' => now(), 'closed_by' => (int) $request->user()->id]);

        return redirect()->route('teacher.attendance.show', $session)
            ->with('success', 'Absensi ditutup. Perubahan selanjutnya hanya bisa dilakukan admin lewat koreksi.');
    }

    public function destroy(Request $request, AttendanceSession $session): RedirectResponse
    {
        if ($redirect = $this->guardEditable($request, $session)) {
            return $redirect;
        }

        $taId = (int) $session->teaching_assignment_id;

        DB::transaction(function () use ($session) {
            $session->records()->delete();
            $session->delete();
        });

        return redirect()->route('teacher.attendance.index', ['ta' => $taId])
            ->with('success', 'Sesi absensi dihapus.');
    }

    public function recap(Request $request): View
    {
        [$periods, $period, $running, $labels, $selected] = $this->context($request);

        $rows = collect();
        $sessionCount = 0;

        if ($selected) {
            $ta = TeachingAssignment::findOrFail($selected);
            $stats = AttendanceStats::byStudent(AttendanceStats::rows([$selected]));

            $rows = AttendanceStats::members((int) $ta->class_id)->map(
                fn ($member) => ($stats->get($member->id) ?? AttendanceStats::sum(collect()))
                    + ['id' => $member->id, 'name' => $member->name, 'is_active' => (bool) $member->is_active]
            );

            $sessionCount = AttendanceSession::where('teaching_assignment_id', $selected)->whereNotNull('closed_at')->count();
        }

        return view('teacher.attendance.recap', compact('periods', 'period', 'running', 'labels', 'selected', 'rows', 'sessionCount'));
    }

    /** [periods, period, running, labels, selected] untuk halaman dengan pilihan periode dan mapel. */
    private function context(Request $request): array
    {
        [$periods, $period, $ids, $running] = Period::choose(
            $this->teachingAssignmentIds($request, false),
            $request->query('period')
        );

        $labels = $this->assignmentLabels($ids);
        $selected = (int) $request->query('ta');
        $selected = isset($labels[$selected]) ? $selected : array_key_first($labels);

        return [$periods, $period, $running, $labels, $selected];
    }

    /** Sesi harus milik guru ini (semua periode). */
    private function authorizeSession(Request $request, AttendanceSession $session): void
    {
        abort_unless(
            in_array((int) $session->teaching_assignment_id, $this->teachingAssignmentIds($request, false), true),
            403
        );
    }

    private function isCurrent(Request $request, AttendanceSession $session): bool
    {
        return in_array((int) $session->teaching_assignment_id, $this->teachingAssignmentIds($request), true);
    }

    /** Untuk aksi yang mengubah: sesi masih terbuka dan periodenya berjalan. */
    private function guardEditable(Request $request, AttendanceSession $session): ?RedirectResponse
    {
        $this->authorizeSession($request, $session);

        if ($session->is_closed) {
            return redirect()->route('teacher.attendance.show', $session)
                ->with('error', 'Absensi sudah ditutup. Perubahan hanya bisa dilakukan admin lewat koreksi.');
        }

        if (! $this->isCurrent($request, $session)) {
            return redirect()->route('teacher.attendance.show', $session)
                ->with('error', 'Absensi periode arsip hanya bisa dilihat.');
        }

        return null;
    }
}
