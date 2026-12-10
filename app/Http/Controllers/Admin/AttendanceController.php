<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\AttendanceStats;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin: melihat semua absensi, rekap, ekspor, siswa berisiko, dan koreksi bercatatan audit. */
class AttendanceController extends Controller
{
    private const PER_PAGE_STUDENTS = 30;

    public function index(Request $request): View
    {
        $scope = $this->scope($request);
        $f = $scope['filters'];
        $tas = $scope['tas'];
        $tasById = $tas->keyBy('id');

        $rows = AttendanceStats::rows($scope['taIds'], $f['from'], $f['to'], $scope['studentIds']);
        $users = User::whereIn('id', $rows->pluck('student_id')->unique()->all())->get(['id', 'name', 'email'])->keyBy('id');

        $list = $rows->groupBy('student_id')->map(function ($group, $id) use ($tasById, $users) {
            $ta = $tasById->get($group->first()->ta_id);

            return AttendanceStats::sum($group, (int) $id) + [
                'name' => $users->get((int) $id)?->name ?? '-',
                'email' => $users->get((int) $id)?->email ?? '',
                'class' => $ta?->classroom?->name ?? '-',
                'class_id' => $ta?->class_id,
            ];
        })->sortBy(fn ($r) => $r['class'] . '|' . $r['name'])->values();

        $byClass = $rows->groupBy(fn ($r) => $tasById->get($r->ta_id)?->class_id)->map(function ($group, $classId) use ($tasById, $list) {
            $sum = AttendanceStats::sum($group);

            return [
                'name' => $tasById->get($group->first()->ta_id)?->classroom?->name ?? '-',
                'percent' => $sum['percent'],
                'total' => $sum['total'],
                'students' => $group->pluck('student_id')->unique()->count(),
                'risk' => $list->where('class_id', $classId)->where('risk', true)->count(),
            ];
        })->sortBy('name')->values();

        $year = AcademicYear::find($f['year_id']);
        $active = Period::active();
        $yearActive = $active && $year && (int) $active->id === (int) $year->id;

        $risk = $list->where('risk', true)
            ->sortBy(fn ($r) => $r['percent'] ?? 0)
            ->take(20)
            ->values()
            ->map(function ($r) use ($f, $year) {
                $pct = $r['percent'] ?? 0;
                $level = ($pct < AttendanceStats::minPercent() && $r['a'] > AttendanceStats::maxAlpha()) ? 2 : 1;
                $message = sprintf(
                    'Kehadiran %s%% (batas minimal %d%%), alpa %d kali pada semester %s tahun ajaran %s.',
                    $pct, AttendanceStats::minPercent(), $r['a'], Period::label((int) $f['semester']), $year?->name ?? '-'
                );

                return $r + ['warn_url' => route('admin.warnings.create', [
                    'student_id' => $r['student_id'], 'category' => 'absensi', 'level' => $level, 'message' => $message,
                ])];
            });

        $page = max(1, (int) $request->query('sp', 1));
        $students = new LengthAwarePaginator(
            $list->forPage($page, self::PER_PAGE_STUDENTS)->values(),
            $list->count(),
            self::PER_PAGE_STUDENTS,
            $page,
            ['path' => $request->url(), 'pageName' => 'sp', 'query' => $request->query()]
        );

        $sessions = AttendanceSession::whereIn('teaching_assignment_id', $scope['taIds'])
            ->when($f['from'], fn ($q) => $q->whereDate('meeting_date', '>=', $f['from']))
            ->when($f['to'], fn ($q) => $q->whereDate('meeting_date', '<=', $f['to']))
            ->with(['teachingAssignment.classroom:id,name', 'teachingAssignment.subject:id,name'])
            ->withCount(['records', 'records as corrected_count' => fn ($q) => $q->whereHas('corrections')])
            ->orderByDesc('meeting_date')->orderByDesc('id')
            ->paginate(15, ['*'], 'sessions_page')
            ->withQueryString();

        return view('admin.attendance.index', [
            'f' => $f,
            'years' => AcademicYear::orderByDesc('start_date')->get(),
            'classes' => Classroom::where('academic_year_id', $f['year_id'])->orderBy('grade_level')->orderBy('name')->get(),
            'subjects' => Subject::orderBy('name')->get(),
            'byClass' => $byClass,
            'risk' => $risk,
            'students' => $students,
            'sessions' => $sessions,
            'yearActive' => $yearActive,
            'minPercent' => AttendanceStats::minPercent(),
            'maxAlpha' => AttendanceStats::maxAlpha(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $scope = $this->scope($request);
        $f = $scope['filters'];

        $query = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->join('teaching_assignments as ta', 'ta.id', '=', 's.teaching_assignment_id')
            ->join('classes as c', 'c.id', '=', 'ta.class_id')
            ->join('academic_years as ay', 'ay.id', '=', 'c.academic_year_id')
            ->join('subjects as sb', 'sb.id', '=', 'ta.subject_id')
            ->join('users as u', 'u.id', '=', 'r.student_id')
            ->whereIn('s.teaching_assignment_id', $scope['taIds'])
            ->when($f['from'], fn ($q) => $q->whereDate('s.meeting_date', '>=', $f['from']))
            ->when($f['to'], fn ($q) => $q->whereDate('s.meeting_date', '<=', $f['to']))
            ->when($scope['studentIds'] !== null, fn ($q) => $q->whereIn('r.student_id', $scope['studentIds']))
            ->orderBy('c.name')->orderBy('sb.name')->orderBy('s.meeting_number')->orderBy('u.name')
            ->selectRaw("ay.name as year_name, ta.semester, c.name as class_name, sb.name as subject_name,
                s.meeting_number, s.meeting_date, s.closed_at, u.name as student_name, u.email,
                r.status, r.note,
                (EXISTS (SELECT 1 FROM attendance_corrections ac WHERE ac.attendance_record_id = r.id)) as corrected");

        $headers = ['Tahun ajaran', 'Semester', 'Kelas', 'Mapel', 'Pertemuan', 'Tanggal', 'Status sesi', 'Siswa', 'Email', 'Status', 'Catatan', 'Dikoreksi admin'];

        return response()->streamDownload(function () use ($query, $headers) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';', '"', '\\');

            foreach ($query->cursor() as $r) {
                $row = [
                    $r->year_name,
                    Period::label((int) $r->semester),
                    $r->class_name,
                    $r->subject_name,
                    $r->meeting_number,
                    substr((string) $r->meeting_date, 0, 10),
                    $r->closed_at ? 'Ditutup' : 'Terbuka',
                    $r->student_name,
                    $r->email,
                    AttendanceStats::STATUSES[$r->status] ?? $r->status,
                    $r->note,
                    $r->corrected ? 'Ya' : 'Tidak',
                ];

                fputcsv($out, array_map(fn ($v) => $this->cell($v), $row), ';', '"', '\\');
            }

            fclose($out);
        }, 'absensi-' . date('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, AttendanceSession $session): View
    {
        $session->load(['teachingAssignment.classroom', 'teachingAssignment.subject', 'teachingAssignment.teacher:id,name']);

        $records = $session->records()->withCount('corrections')->get()->keyBy('student_id');

        return view('admin.attendance.show', [
            'session' => $session,
            'ta' => $session->teachingAssignment,
            'members' => AttendanceStats::members((int) $session->teachingAssignment->class_id),
            'records' => $records,
            'corrections' => AttendanceCorrection::whereIn('attendance_record_id', $records->pluck('id')->all())
                ->with(['student:id,name', 'corrector:id,name'])->latest()->latest('id')->get(),
            'selected' => (int) $request->query('student'),
        ]);
    }

    public function correct(Request $request, AttendanceSession $session): RedirectResponse
    {
        if (! $session->is_closed) {
            return back()->with('error', 'Koreksi hanya untuk sesi yang sudah ditutup. Sesi terbuka masih diisi oleh guru.');
        }

        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'new_status' => ['required', 'in:H,S,I,A'],
            'note' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:1000'],
            'approved_by_name' => ['required', 'string', 'max:150'],
            'approval_reference' => ['required', 'string', 'max:255'],
        ], [
            'student_id.required' => 'Pilih siswa yang dikoreksi.',
            'new_status.required' => 'Status baru wajib dipilih.',
            'new_status.in' => 'Status harus H, S, I, atau A.',
            'reason.required' => 'Alasan koreksi wajib diisi.',
            'approved_by_name.required' => 'Nama penyetuju wajib diisi.',
            'approval_reference.required' => 'Referensi persetujuan offline (nomor atau tanggal berita acara) wajib diisi.',
        ]);

        $classId = (int) $session->teachingAssignment->class_id;
        $studentId = (int) $data['student_id'];

        if (! ClassMember::where('class_id', $classId)->where('student_id', $studentId)->exists()) {
            return back()->withInput()->with('error', 'Siswa itu bukan anggota kelas pada sesi ini.');
        }

        $adminId = (int) $request->user()->id;

        $result = DB::transaction(function () use ($session, $data, $studentId, $adminId) {
            $record = AttendanceRecord::where('attendance_session_id', $session->id)
                ->where('student_id', $studentId)->lockForUpdate()->first();

            $old = $record?->status;

            if ($old === $data['new_status']) {
                return 'same';
            }

            if ($record) {
                $record->update([
                    'status' => $data['new_status'],
                    'note' => ($data['note'] ?? null) ?: $record->note,
                ]);
            } else {
                $record = AttendanceRecord::create([
                    'attendance_session_id' => $session->id,
                    'student_id' => $studentId,
                    'status' => $data['new_status'],
                    'note' => ($data['note'] ?? null) ?: null,
                    'recorded_by' => $adminId,
                ]);
            }

            AttendanceCorrection::create([
                'attendance_record_id' => $record->id,
                'student_id' => $studentId,
                'old_status' => $old,
                'new_status' => $data['new_status'],
                'reason' => $data['reason'],
                'approved_by_name' => $data['approved_by_name'],
                'approval_reference' => $data['approval_reference'],
                'corrected_by' => $adminId,
            ]);

            return 'ok';
        });

        if ($result === 'same') {
            return back()->withInput()->with('error', 'Status baru sama dengan status saat ini, tidak ada yang dikoreksi.');
        }

        return redirect()->route('admin.attendance.show', $session)
            ->with('success', 'Koreksi dicatat. Riwayatnya tersimpan permanen.');
    }

    public function corrections(): View
    {
        return view('admin.attendance.corrections', [
            'corrections' => AttendanceCorrection::with([
                'student:id,name',
                'corrector:id,name',
                'record.session.teachingAssignment.subject:id,name',
                'record.session.teachingAssignment.classroom:id,name',
            ])->latest()->latest('id')->paginate(15),
        ]);
    }

    /** Filter dan daftar penugasan yang dicakup (dipakai halaman utama dan ekspor). */
    private function scope(Request $request): array
    {
        $active = Period::active();

        $yearId = (int) $request->query('year_id') ?: (int) ($active?->id ?? 0);
        $semester = (int) $request->query('semester');
        if (! in_array($semester, [1, 2], true)) {
            $semester = ($active && (int) $active->id === $yearId) ? (int) $active->active_semester : 1;
        }

        $classId = (int) $request->query('class_id') ?: null;
        $subjectId = (int) $request->query('subject_id') ?: null;
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));
        $q = trim((string) $request->query('q', ''));

        $tas = TeachingAssignment::where('semester', $semester)
            ->whereHas('classroom', fn ($c) => $c->where('academic_year_id', $yearId)
                ->when($classId, fn ($x) => $x->where('classes.id', $classId)))
            ->when($subjectId, fn ($x) => $x->where('subject_id', $subjectId))
            ->with(['classroom:id,name,grade_level', 'subject:id,name'])
            ->get();

        $studentIds = null;
        if ($q !== '') {
            $studentIds = User::where('role', 'siswa')
                ->where(fn ($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('email', 'like', '%' . $q . '%'))
                ->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        return [
            'filters' => [
                'year_id' => $yearId, 'semester' => $semester, 'class_id' => $classId,
                'subject_id' => $subjectId, 'from' => $from, 'to' => $to, 'q' => $q,
            ],
            'tas' => $tas,
            'taIds' => $tas->pluck('id')->map(fn ($v) => (int) $v)->all(),
            'studentIds' => $studentIds,
        ];
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    /** Cegah rumus Excel (CSV injection) pada sel yang diawali karakter berbahaya. */
    private function cell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}
