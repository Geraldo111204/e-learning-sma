<#
  FASE 4 - F4 absensi (sesi per pertemuan, tutup absensi, koreksi admin dengan persetujuan offline, rekap, ekspor CSV, siswa berisiko)
  Bergantung pada FASE 2a (Notice) dan FASE 3 (StudentWarning, form peringatan terisi otomatis).
  Skrip ini hanya berisi karakter ASCII (aman untuk Windows PowerShell 5.1 dan PowerShell 7).
#>
param(
    [switch]$SkipTests,
    [switch]$SkipBuild,
    [switch]$Yes
)

$ErrorActionPreference = 'Stop'

if (-not ((Test-Path 'artisan') -and (Test-Path 'composer.json'))) {
    throw 'Jalankan skrip ini dari ROOT proyek Laravel (folder yang berisi artisan dan composer.json).'
}

if (-not (Test-Path 'app/Models/StudentWarning.php')) {
    throw 'app/Models/StudentWarning.php tidak ditemukan. Jalankan FASE 3 dulu.'
}

$root = (Get-Location).Path
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
$backupRoot = Join-Path $root ('_backup_fase4_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

function Backup-ProjectFile([string]$Path) {
    $src = Join-Path $root $Path
    if (-not (Test-Path -LiteralPath $src)) { return }
    $dst = Join-Path $backupRoot $Path
    $dstDir = Split-Path $dst -Parent
    if (-not (Test-Path -LiteralPath $dstDir)) { New-Item -ItemType Directory -Path $dstDir -Force | Out-Null }
    Copy-Item -LiteralPath $src -Destination $dst -Force
}

function Write-ProjectFile([string]$Path, [string]$Content) {
    $full = Join-Path $root $Path
    $Content = $Content -replace "`r`n", "`n"
    if (-not $Content.EndsWith("`n")) { $Content += "`n" }
    if (Test-Path -LiteralPath $full) {
        $existing = [System.IO.File]::ReadAllText($full, $utf8)
        if ($existing -ceq $Content) { Write-Host "SAMA $Path"; return }
        Backup-ProjectFile $Path
    }
    $dir = Split-Path $full -Parent
    if (-not (Test-Path -LiteralPath $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    [System.IO.File]::WriteAllText($full, $Content, $utf8)
    Write-Host "OK   $Path"
}

function Invoke-Step([string]$Label, [scriptblock]$Cmd) {
    Write-Host ">> $Label" -ForegroundColor Cyan
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $Cmd } finally { $ErrorActionPreference = $old }
    if ($LASTEXITCODE -ne 0) { throw "Langkah gagal: $Label (kode $LASTEXITCODE)" }
}

Write-Host '=== FASE 4: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# Config
# ---------------------------------------------------------------------------

Write-ProjectFile 'config/attendance.php' @'
<?php

return [

    // Kehadiran (persen) di bawah angka ini dianggap berisiko.
    'min_percent' => (int) env('ATTENDANCE_MIN_PERCENT', 75),

    // Jumlah alpa di atas angka ini dianggap berisiko.
    'max_alpha' => (int) env('ATTENDANCE_MAX_ALPHA', 3),

];
'@

# ---------------------------------------------------------------------------
# Migration
# ---------------------------------------------------------------------------

Write-ProjectFile 'database/migrations/2026_12_09_400000_create_attendance_sessions_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teaching_assignment_id')->constrained('teaching_assignments')->restrictOnDelete();
            $table->unsignedSmallInteger('meeting_number');
            $table->date('meeting_date');
            $table->string('topic')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['teaching_assignment_id', 'meeting_number'], 'attendance_sessions_ta_meeting_unique');
            $table->index('meeting_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_sessions');
    }
};
'@

Write-ProjectFile 'database/migrations/2026_12_09_400100_create_attendance_records_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            // H hadir, S sakit, I izin, A alpa
            $table->string('status', 1);
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['attendance_session_id', 'student_id'], 'attendance_records_session_student_unique');
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
'@

Write-ProjectFile 'database/migrations/2026_12_09_400200_create_attendance_corrections_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan audit: koreksi absensi pada sesi yang sudah ditutup. Tidak pernah dihapus.
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained('attendance_records')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            // Kosong bila siswa sebelumnya tidak punya catatan di sesi itu.
            $table->string('old_status', 1)->nullable();
            $table->string('new_status', 1);
            $table->text('reason');
            // Persetujuan terjadi OFFLINE; admin hanya mencatatnya.
            $table->string('approved_by_name');
            $table->string('approval_reference');
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
    }
};
'@

# ---------------------------------------------------------------------------
# Model
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Models/AttendanceSession.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu pertemuan absensi untuk satu penugasan mengajar. */
class AttendanceSession extends Model
{
    protected $fillable = [
        'teaching_assignment_id', 'meeting_number', 'meeting_date', 'topic', 'closed_at', 'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'meeting_number' => 'integer',
            'meeting_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function getIsClosedAttribute(): bool
    {
        return $this->closed_at !== null;
    }
}
'@

Write-ProjectFile 'app/Models/AttendanceRecord.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    protected $fillable = ['attendance_session_id', 'student_id', 'status', 'note', 'recorded_by'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }
}
'@

Write-ProjectFile 'app/Models/AttendanceCorrection.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan audit koreksi absensi oleh admin. */
class AttendanceCorrection extends Model
{
    protected $fillable = [
        'attendance_record_id', 'student_id', 'old_status', 'new_status',
        'reason', 'approved_by_name', 'approval_reference', 'corrected_by',
    ];

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
'@

# ---------------------------------------------------------------------------
# Support: hitungan kehadiran (satu sumber kebenaran)
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Support/AttendanceStats.php' @'
<?php

namespace App\Support;

use App\Models\ClassMember;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hitungan kehadiran. Hanya sesi yang sudah DITUTUP yang dihitung,
 * penyebutnya adalah jumlah catatan siswa itu pada sesi tertutup.
 */
class AttendanceStats
{
    public const STATUSES = ['H' => 'Hadir', 'S' => 'Sakit', 'I' => 'Izin', 'A' => 'Alpa'];

    public const BADGES = ['H' => 'badge-success', 'S' => 'badge-primary', 'I' => 'badge-warning', 'A' => 'badge-danger'];

    public static function minPercent(): int
    {
        return (int) config('attendance.min_percent', 75);
    }

    public static function maxAlpha(): int
    {
        return (int) config('attendance.max_alpha', 3);
    }

    public static function percent(int $hadir, int $total): ?float
    {
        return $total > 0 ? round($hadir / $total * 100, 1) : null;
    }

    public static function isRisk(?float $percent, int $alpha): bool
    {
        return ($percent !== null && $percent < self::minPercent()) || $alpha > self::maxAlpha();
    }

    /** Daftar anggota kelas (semua status akun), urut nama. */
    public static function members(int $classId): Collection
    {
        return User::whereIn('id', ClassMember::where('class_id', $classId)->select('student_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'is_active']);
    }

    /**
     * Baris per (siswa, penugasan): student_id, ta_id, h, s, i, a, total.
     * $studentIds null = semua siswa; array kosong = tidak ada siswa.
     */
    public static function rows(array $taIds, ?string $from = null, ?string $to = null, ?array $studentIds = null): Collection
    {
        if ($taIds === [] || $studentIds === []) {
            return collect();
        }

        return DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->whereNotNull('s.closed_at')
            ->whereIn('s.teaching_assignment_id', $taIds)
            ->when($from, fn ($q) => $q->whereDate('s.meeting_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('s.meeting_date', '<=', $to))
            ->when($studentIds !== null, fn ($q) => $q->whereIn('r.student_id', $studentIds))
            ->groupBy('r.student_id', 's.teaching_assignment_id')
            ->selectRaw("r.student_id, s.teaching_assignment_id as ta_id,
                SUM(CASE WHEN r.status = 'H' THEN 1 ELSE 0 END) as h_n,
                SUM(CASE WHEN r.status = 'S' THEN 1 ELSE 0 END) as s_n,
                SUM(CASE WHEN r.status = 'I' THEN 1 ELSE 0 END) as i_n,
                SUM(CASE WHEN r.status = 'A' THEN 1 ELSE 0 END) as a_n,
                COUNT(*) as total")
            ->get()
            ->map(fn ($r) => (object) [
                'student_id' => (int) $r->student_id,
                'ta_id' => (int) $r->ta_id,
                'h' => (int) $r->h_n,
                's' => (int) $r->s_n,
                'i' => (int) $r->i_n,
                'a' => (int) $r->a_n,
                'total' => (int) $r->total,
            ]);
    }

    /** Jumlahkan sekumpulan baris menjadi satu ringkasan. */
    public static function sum(Collection $rows, int $studentId = 0): array
    {
        $h = (int) $rows->sum('h');
        $s = (int) $rows->sum('s');
        $i = (int) $rows->sum('i');
        $a = (int) $rows->sum('a');
        $total = (int) $rows->sum('total');
        $percent = self::percent($h, $total);

        return [
            'student_id' => $studentId,
            'h' => $h, 's' => $s, 'i' => $i, 'a' => $a,
            'total' => $total,
            'percent' => $percent,
            'risk' => self::isRisk($percent, $a),
        ];
    }

    /** Ringkasan per siswa (kunci: student_id). */
    public static function byStudent(Collection $rows): Collection
    {
        return $rows->groupBy('student_id')->map(fn ($group, $id) => self::sum($group, (int) $id));
    }

    public static function forStudent(int $studentId, array $taIds): array
    {
        return self::sum(self::rows($taIds, null, null, [$studentId]), $studentId);
    }
}
'@

# ---------------------------------------------------------------------------
# Controller guru
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Teacher/AttendanceController.php' @'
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
'@

# ---------------------------------------------------------------------------
# Controller admin
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/AttendanceController.php' @'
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
'@

# ---------------------------------------------------------------------------
# Controller siswa
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Student/AttendanceController.php' @'
<?php

namespace App\Http\Controllers\Student;

use App\Support\AttendanceStats;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);

        [$periods, $period, $ids, $running] = Period::choose(
            $this->myAssignmentIds($user->id, false),
            $request->query('period')
        );

        $labels = $this->assignmentLabels($ids);
        asort($labels);

        $rows = AttendanceStats::rows($ids, null, null, [(int) $user->id]);
        $byTa = $rows->keyBy('ta_id');

        $meetings = $ids === [] ? collect() : DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->where('r.student_id', $user->id)
            ->whereIn('s.teaching_assignment_id', $ids)
            ->whereNotNull('s.closed_at')
            ->orderBy('s.meeting_number')
            ->selectRaw('s.teaching_assignment_id as ta_id, s.meeting_number, s.meeting_date, s.topic, r.status, r.note,
                (EXISTS (SELECT 1 FROM attendance_corrections ac WHERE ac.attendance_record_id = r.id)) as corrected')
            ->get()
            ->groupBy('ta_id');

        $subjects = [];
        foreach ($labels as $id => $label) {
            $row = $byTa->get($id);

            $subjects[] = [
                'label' => $label,
                'sum' => AttendanceStats::sum($row ? collect([$row]) : collect()),
                'meetings' => $meetings->get($id, collect()),
            ];
        }

        return view('student.attendance.index', [
            'periods' => $periods,
            'period' => $period,
            'running' => $running,
            'subjects' => $subjects,
            'overall' => AttendanceStats::sum($rows, (int) $user->id),
            'minPercent' => AttendanceStats::minPercent(),
            'maxAlpha' => AttendanceStats::maxAlpha(),
        ]);
    }
}
'@

# ---------------------------------------------------------------------------
# Route, menu
# ---------------------------------------------------------------------------

Write-ProjectFile 'routes/absensi.php' @'
<?php

use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Student\AttendanceController as StudentAttendanceController;
use App\Http\Controllers\Teacher\AttendanceController as TeacherAttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher/attendance')->name('teacher.attendance.')->group(function () {
    Route::get('/', [TeacherAttendanceController::class, 'index'])->name('index');
    Route::post('/sessions', [TeacherAttendanceController::class, 'store'])->name('store');
    Route::get('/recap', [TeacherAttendanceController::class, 'recap'])->name('recap');
    Route::get('/sessions/{session}', [TeacherAttendanceController::class, 'show'])->name('show');
    Route::put('/sessions/{session}', [TeacherAttendanceController::class, 'save'])->name('save');
    Route::post('/sessions/{session}/close', [TeacherAttendanceController::class, 'close'])->name('close');
    Route::delete('/sessions/{session}', [TeacherAttendanceController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin/attendance')->name('admin.attendance.')->group(function () {
    Route::get('/', [AdminAttendanceController::class, 'index'])->name('index');
    Route::get('/export', [AdminAttendanceController::class, 'export'])->name('export');
    Route::get('/corrections', [AdminAttendanceController::class, 'corrections'])->name('corrections');
    Route::get('/sessions/{session}', [AdminAttendanceController::class, 'show'])->name('show');
    Route::post('/sessions/{session}/corrections', [AdminAttendanceController::class, 'correct'])->name('correct');
});

Route::middleware(['auth', 'role:siswa'])->prefix('student/attendance')->name('student.attendance.')->group(function () {
    Route::get('/', [StudentAttendanceController::class, 'index'])->name('index');
});
'@

Write-ProjectFile 'routes/web.php' @'
<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = auth()->user();

    return $user
        ? redirect()->route($user->role . '.dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'role:admin'])->get('/admin', [DashboardController::class, 'admin'])->name('admin.dashboard');
Route::middleware(['auth', 'role:guru'])->get('/guru', [DashboardController::class, 'guru'])->name('guru.dashboard');
Route::middleware(['auth', 'role:siswa'])->get('/siswa', [DashboardController::class, 'siswa'])->name('siswa.dashboard');

// Akademik dan akun (Aldo)
require __DIR__.'/admin.php';
require __DIR__.'/kelas.php';
require __DIR__.'/profil.php';

// Materi (Daniel) dan tugas
require __DIR__.'/materi.php';
require __DIR__.'/tugas.php';

// Ujian dan penilaian (Riski)
require __DIR__.'/assessment.php';
require __DIR__.'/assessment_student.php';
require __DIR__.'/assessment_reports.php';

// Pemberitahuan (semua role)
require __DIR__.'/pemberitahuan.php';

// Peringatan siswa (admin dan siswa)
require __DIR__.'/peringatan.php';

// Absensi (guru, admin, siswa)
require __DIR__.'/absensi.php';
'@

Write-ProjectFile 'config/menu.php' @'
<?php

// Daftar menu navigasi per role.
// 'route' = nama route, 'match' = pola route untuk menandai menu aktif,
// 'group' = judul kelompok di sidebar.

return [

    'admin' => [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard'],
        ['group' => 'Data Induk', 'label' => 'Pengguna', 'route' => 'admin.users.index', 'match' => 'admin.users.*'],
        ['group' => 'Data Induk', 'label' => 'Mata Pelajaran', 'route' => 'admin.subjects.index', 'match' => 'admin.subjects.*'],
        ['group' => 'Akademik', 'label' => 'Tahun Ajaran', 'route' => 'admin.academic-years.index', 'match' => 'admin.academic-years.*'],
        ['group' => 'Akademik', 'label' => 'Kelas', 'route' => 'admin.classes.index', 'match' => 'admin.classes.*'],
        ['group' => 'Akademik', 'label' => 'Penugasan Guru', 'route' => 'admin.teaching-assignments.index', 'match' => 'admin.teaching-assignments.*'],
        ['group' => 'Akhir Periode', 'label' => 'Semester', 'route' => 'admin.semester.show', 'match' => 'admin.semester.*'],
        ['group' => 'Akhir Periode', 'label' => 'Kenaikan Kelas', 'route' => 'admin.promotion.show', 'match' => 'admin.promotion.*'],
        ['group' => 'Kesiswaan', 'label' => 'Absensi', 'route' => 'admin.attendance.index', 'match' => 'admin.attendance.*'],
        ['group' => 'Kesiswaan', 'label' => 'Peringatan Siswa', 'route' => 'admin.warnings.index', 'match' => 'admin.warnings.*'],
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

    'guru' => [
        ['label' => 'Dashboard', 'route' => 'guru.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'guru.classes.index', 'match' => 'guru.classes.*'],
        ['group' => 'Pembelajaran', 'label' => 'Materi', 'route' => 'teacher.materials.index', 'match' => 'teacher.materials.*'],
        ['group' => 'Pembelajaran', 'label' => 'Absensi', 'route' => 'teacher.attendance.index', 'match' => 'teacher.attendance.*'],
        ['group' => 'Pembelajaran', 'label' => 'Tugas', 'route' => 'teacher.assignments.index', 'match' => 'teacher.assignments.*'],
        ['group' => 'Pembelajaran', 'label' => 'Quiz', 'route' => 'teacher.quizzes.index', 'match' => 'teacher.quizzes.*'],
        ['group' => 'Penilaian', 'label' => 'Bobot Nilai', 'route' => 'teacher.weights.index', 'match' => 'teacher.weights.*'],
        ['group' => 'Penilaian', 'label' => 'Rekap Nilai', 'route' => 'teacher.recap.index', 'match' => 'teacher.recap.*'],
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

    'siswa' => [
        ['label' => 'Dashboard', 'route' => 'siswa.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'siswa.classes.index', 'match' => 'siswa.classes.*'],
        ['group' => 'Belajar', 'label' => 'Materi', 'route' => 'materials.index', 'match' => 'materials.*'],
        ['group' => 'Belajar', 'label' => 'Tugas', 'route' => 'student.assignments.index', 'match' => 'student.assignments.*'],
        ['group' => 'Belajar', 'label' => 'Quiz Saya', 'route' => 'student.quizzes.index', 'match' => 'student.quizzes.*'],
        ['group' => 'Hasil', 'label' => 'Nilai Saya', 'route' => 'student.grades.index', 'match' => 'student.grades.*'],
        ['group' => 'Hasil', 'label' => 'Absensi Saya', 'route' => 'student.attendance.index', 'match' => 'student.attendance.*'],
        ['group' => 'Hasil', 'label' => 'Peringatan Saya', 'route' => 'student.warnings.index', 'match' => 'student.warnings.*'],
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

];
'@

# ---------------------------------------------------------------------------
# Dashboard siswa (ringkasan kehadiran)
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/DashboardController.php' @'
<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Notice;
use App\Models\Quiz;
use App\Models\StudentWarning;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\AttendanceStats;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function admin()
    {
        $year = Period::active();
        $yearId = $year?->id ?? 0;

        $classes = Classroom::where('academic_year_id', $yearId)
            ->withCount(['members', 'teachingAssignments' => fn ($q) => $q->where('semester', $year?->active_semester ?? 1)])
            ->orderBy('grade_level')->orderBy('name')->get();

        $teachers = User::where('role', 'guru')->where('is_active', true)->count();
        $students = User::where('role', 'siswa')->where('is_active', true)->count();
        $subjects = Subject::count();

        // Siswa lulusan (pernah di kelas XII tahun sebelumnya) tidak perlu ditempatkan lagi.
        $unplaced = User::where('role', 'siswa')->where('is_active', true)
            ->whereDoesntHave('classrooms', fn ($q) => $q->where('classes.academic_year_id', $yearId))
            ->whereDoesntHave('classrooms', fn ($q) => $q->where('classes.grade_level', 12))
            ->count();

        $steps = [
            ['Aktifkan tahun ajaran', (bool) $year, route('admin.academic-years.index')],
            ['Tambah mata pelajaran', $subjects > 0, route('admin.subjects.index')],
            ['Buat kelas tahun ajaran aktif', $classes->isNotEmpty(), route('admin.classes.index')],
            ['Daftarkan akun guru', $teachers > 0, route('admin.users.import', 'guru')],
            ['Daftarkan akun siswa', $students > 0, route('admin.users.import', 'siswa')],
            ['Tempatkan semua siswa ke kelas', $students > 0 && $unplaced === 0, route('admin.classes.index')],
            ['Tugaskan guru di setiap kelas', $classes->isNotEmpty() && $classes->every(fn ($c) => $c->teaching_assignments_count > 0), route('admin.teaching-assignments.index')],
        ];

        $panel = GradeCompleteness::panel();

        return view('dashboards.admin', compact('year', 'classes', 'teachers', 'students', 'subjects', 'unplaced', 'steps') + [
            'groups' => $panel['groups'],
            'summary' => $panel['summary'],
            'last' => $panel['last'],
        ]);
    }

    public function guru(Request $request)
    {
        $user = $request->user();
        $year = Period::active();

        $assignments = TeachingAssignment::where('teacher_id', $user->id)
            ->current()
            ->with(['subject', 'classroom' => fn ($q) => $q->withCount('students')])
            ->get()
            ->sortBy(fn ($ta) => sprintf('%02d %s %s', $ta->classroom->grade_level, $ta->classroom->name, $ta->subject->name))
            ->values();

        $ids = $assignments->pluck('id');

        $toGrade = Submission::whereNull('graded_at')
            ->whereHas('assignment', fn ($q) => $q->whereIn('teaching_assignment_id', $ids))
            ->with(['assignment', 'student'])
            ->oldest('submitted_at')
            ->get();

        $essays = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->join('users as u', 'u.id', '=', 'qa.student_id')
            ->whereIn('q.teaching_assignment_id', $ids)
            ->whereNotNull('qa.submitted_at')
            ->whereNull('qa.score')
            ->orderBy('qa.submitted_at')
            ->get(['qa.id', 'q.id as quiz_id', 'q.title', 'u.name']);

        $drafts = Quiz::whereIn('teaching_assignment_id', $ids)->where('is_published', false)->get();

        // Pengingat dari admin yang belum dibaca, dan checklist kelengkapan kelas guru ini.
        $reminders = Notice::where('recipient_id', $user->id)
            ->where('type', 'grade_reminder')
            ->whereNull('read_at')
            ->with('sender:id,name')
            ->latest()
            ->get();

        $checklist = $year
            ? GradeCompleteness::forPeriod($year, (int) $year->active_semester, (int) $user->id)
            : collect();

        return view('dashboards.guru', [
            'year' => $year,
            'assignments' => $assignments,
            'studentCount' => $assignments->unique('class_id')->sum(fn ($ta) => $ta->classroom->students_count),
            'toGrade' => $toGrade,
            'essays' => $essays,
            'drafts' => $drafts,
            'reminders' => $reminders,
            'checklist' => $checklist,
        ]);
    }

    public function siswa(Request $request)
    {
        $studentId = $request->user()->id;

        $classroom = Classroom::whereHas('students', fn ($q) => $q->where('users.id', $studentId))
            ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
            ->with('academicYear')
            ->first();

        $assignments = $classroom
            ? $classroom->teachingAssignments()->current()->with(['subject', 'teacher'])->get()->sortBy('subject.name')->values()
            : collect();

        $ids = $assignments->pluck('id');

        $tasks = Assignment::whereIn('teaching_assignment_id', $ids)
            ->where('is_published', true)
            ->where('deadline_at', '>=', now())
            ->whereDoesntHave('submissions', fn ($q) => $q->where('student_id', $studentId))
            ->orderBy('deadline_at')
            ->get();

        $quizzes = Quiz::whereIn('teaching_assignment_id', $ids)
            ->where('is_published', true)
            ->where('end_at', '>=', now())
            ->whereNotIn('id', DB::table('quiz_attempts')->where('student_id', $studentId)->whereNotNull('submitted_at')->select('quiz_id'))
            ->orderBy('start_at')
            ->get();

        $subjectNames = $assignments->mapWithKeys(fn ($ta) => [$ta->id => $ta->subject->name]);

        // Peringatan aktif dari admin: yang belum dibaca dan tingkat berat tampil lebih dulu.
        $warnings = StudentWarning::where('student_id', $studentId)
            ->whereNull('revoked_at')
            ->orderByRaw('CASE WHEN acknowledged_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('level')
            ->latest()
            ->get();

        // Ringkasan kehadiran periode berjalan (hanya sesi yang sudah ditutup guru).
        $attendance = AttendanceStats::forStudent((int) $studentId, $ids->map(fn ($v) => (int) $v)->all());

        return view('dashboards.siswa', compact('classroom', 'assignments', 'tasks', 'quizzes', 'subjectNames', 'warnings', 'attendance'));
    }
}
'@

Write-ProjectFile 'resources/views/dashboards/siswa.blade.php' @'
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('dashboards._hero', ['text' => $classroom
        ? 'Kelas '.$classroom->name.', tahun ajaran '.$classroom->academicYear->name.', semester '.\App\Support\Period::label($classroom->academicYear->active_semester).'.'
        : 'Kamu tidak terdaftar di kelas pada tahun ajaran aktif.'])

    @include('student.warnings._banner', ['warnings' => $warnings])

    @if (! $classroom)
        <div class="card">
            <p class="empty">Hubungi admin bila seharusnya kamu punya kelas. Nilai dari tahun sebelumnya tetap bisa dilihat di menu Nilai Saya.</p>
        </div>
    @else
        @if (($attendance['total'] ?? 0) > 0)
            <div class="card mb-5">
                <div class="card-head">
                    <h3 class="card-title">Kehadiran semester ini</h3>
                    <a href="{{ route('student.attendance.index') }}" class="btn btn-soft btn-sm">Lihat rincian</a>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <span class="badge {{ $attendance['risk'] ? 'badge-danger' : 'badge-success' }} text-sm">{{ $attendance['percent'] === null ? '-' : number_format($attendance['percent'], 1) }}%</span>
                    <span class="text-muted">Hadir {{ $attendance['h'] }} &middot; Sakit {{ $attendance['s'] }} &middot; Izin {{ $attendance['i'] }} &middot; Alpa {{ $attendance['a'] }} dari {{ $attendance['total'] }} catatan</span>
                </div>
                @if ($attendance['risk'])
                    <p class="notice notice-warning mb-0 mt-3">Kehadiranmu di bawah batas minimal {{ config('attendance.min_percent') }}% atau alpamu terlalu banyak. Segera bicarakan dengan wali kelas atau guru.</p>
                @endif
            </div>
        @endif

        <div class="grid gap-5 lg:grid-cols-2">
            <div class="card self-start">
                <div class="card-head"><h3 class="card-title">Tugas yang belum dikumpulkan</h3><span class="badge badge-primary">{{ $tasks->count() }}</span></div>
                @forelse ($tasks as $task)
                    <a href="{{ route('student.assignments.show', $task) }}" class="list-row">
                        <span class="text-sm"><b>{{ $task->title }}</b><br><span class="text-muted">{{ $subjectNames[$task->teaching_assignment_id] }}</span></span>
                        <span class="badge {{ $task->deadline_at->diffInHours(now(), true) < 48 ? 'badge-danger' : 'badge-warning' }}">{{ $task->deadline_at->locale('id')->translatedFormat('d M, H:i') }}</span>
                    </a>
                @empty
                    <p class="empty">Tidak ada tugas yang menunggu.</p>
                @endforelse
            </div>

            <div class="card self-start">
                <div class="card-head"><h3 class="card-title">Quiz</h3><span class="badge badge-primary">{{ $quizzes->count() }}</span></div>
                @forelse ($quizzes as $quiz)
                    <a href="{{ route('student.quizzes.index') }}" class="list-row">
                        <span class="text-sm"><b>{{ $quiz->title }}</b><br><span class="text-muted">{{ $subjectNames[$quiz->teaching_assignment_id] }} &middot; {{ $quiz->duration_minutes }} menit</span></span>
                        @if ($quiz->start_at->isFuture())
                            <span class="badge badge-muted">Dibuka {{ $quiz->start_at->locale('id')->translatedFormat('d M, H:i') }}</span>
                        @else
                            <span class="badge badge-success">Sedang dibuka</span>
                        @endif
                    </a>
                @empty
                    <p class="empty">Tidak ada quiz yang menunggu.</p>
                @endforelse
            </div>
        </div>

        <div class="card mt-5">
            <div class="card-head"><h3 class="card-title">Mata pelajaran</h3><a href="{{ route('materials.index') }}" class="btn btn-soft btn-sm">Buka materi</a></div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($assignments as $ta)
                    <div class="rounded-xl border border-line p-4">
                        <span class="badge badge-primary">{{ $ta->subject->code }}</span>
                        <div class="mt-2 font-semibold">{{ $ta->subject->name }}</div>
                        <div class="text-[13px] text-muted">{{ $ta->teacher->name }}</div>
                    </div>
                @empty
                    <p class="empty sm:col-span-2 xl:col-span-3">Belum ada mata pelajaran.</p>
                @endforelse
            </div>
        </div>
    @endif
@endsection
'@

# ---------------------------------------------------------------------------
# View guru
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/teacher/attendance/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Absensi')
@section('subtitle', 'Catat kehadiran per pertemuan. Setelah ditutup, hanya admin yang bisa mengoreksi.')

@section('content')
    @include('assessment.partials.period')

    @if (! $selected)
        <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
    @else
        <div class="mb-4 flex gap-1 overflow-x-auto">
            @foreach ($labels as $id => $label)
                <a href="{{ route('teacher.attendance.index', ['period' => $period, 'ta' => $id]) }}" class="tab {{ $id === $selected ? 'tab-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <div class="grid gap-5 lg:grid-cols-5">
            @if ($running)
                <form method="POST" action="{{ route('teacher.attendance.store') }}" class="card space-y-4 self-start lg:col-span-2">
                    @csrf
                    <input type="hidden" name="teaching_assignment_id" value="{{ $selected }}">
                    <h2 class="card-title">Sesi baru</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="label">Pertemuan<input type="number" name="meeting_number" min="1" max="60" value="{{ old('meeting_number', $next) }}" class="input mt-1.5" required></label>
                        <label class="label">Tanggal<input type="date" name="meeting_date" value="{{ old('meeting_date', now()->format('Y-m-d')) }}" class="input mt-1.5" required></label>
                    </div>
                    <label class="label">Topik (opsional)<input type="text" name="topic" maxlength="255" value="{{ old('topic') }}" class="input mt-1.5"></label>
                    <button type="submit" class="btn btn-primary w-full">Buat Sesi dan Isi Absensi</button>
                </form>
            @endif

            <div class="card {{ $running ? 'lg:col-span-3' : 'lg:col-span-5' }}">
                <div class="card-head">
                    <h3 class="card-title">Pertemuan ({{ $sessions->count() }})</h3>
                    <a href="{{ route('teacher.attendance.recap', ['period' => $period, 'ta' => $selected]) }}" class="btn btn-soft btn-sm">Rekap kehadiran</a>
                </div>

                @forelse ($sessions as $s)
                    <div class="list-row">
                        <div>
                            <div class="font-bold">
                                Pertemuan {{ $s->meeting_number }}
                                <span class="badge {{ $s->is_closed ? 'badge-success' : 'badge-warning' }} ml-1">{{ $s->is_closed ? 'Ditutup' : 'Terbuka' }}</span>
                            </div>
                            <div class="text-[13px] text-muted">{{ $s->meeting_date->format('d M Y') }}@if ($s->topic) &middot; {{ $s->topic }}@endif</div>
                            <div class="text-[13px] text-muted">Hadir {{ $s->h_count }} &middot; Sakit {{ $s->s_count }} &middot; Izin {{ $s->i_count }} &middot; Alpa {{ $s->a_count }}</div>
                        </div>
                        <a href="{{ route('teacher.attendance.show', $s) }}" class="btn btn-soft btn-sm">{{ ($s->is_closed || ! $running) ? 'Lihat' : 'Isi absensi' }}</a>
                    </div>
                @empty
                    <p class="empty">Belum ada sesi absensi untuk mapel ini.</p>
                @endforelse
            </div>
        </div>
    @endif
@endsection
'@

Write-ProjectFile 'resources/views/teacher/attendance/show.blade.php' @'
@extends('layouts.app')

@section('title', 'Absensi Pertemuan '.$session->meeting_number)
@section('subtitle', $label)

@section('content')
    @php
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('teacher.attendance.index', ['ta' => $session->teaching_assignment_id]) }}" class="btn btn-ghost btn-sm">&larr; Daftar pertemuan</a>
        <span class="badge {{ $session->is_closed ? 'badge-success' : 'badge-warning' }}">{{ $session->is_closed ? 'Ditutup '.$session->closed_at->format('d M Y H:i') : 'Terbuka' }}</span>
    </div>

    @if ($session->is_closed)
        <div class="notice notice-warning">Absensi sudah ditutup. Perubahan hanya bisa dilakukan admin lewat koreksi bercatatan audit.</div>
    @endif

    @if ($editable)
        <form method="POST" action="{{ route('teacher.attendance.save', $session) }}" class="card">
            @csrf
            @method('PUT')

            <div class="grid gap-4 sm:grid-cols-3">
                <label class="label">Tanggal<input type="date" name="meeting_date" value="{{ old('meeting_date', $session->meeting_date->format('Y-m-d')) }}" class="input mt-1.5" required></label>
                <label class="label sm:col-span-2">Topik<input type="text" name="topic" maxlength="255" value="{{ old('topic', $session->topic) }}" class="input mt-1.5"></label>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <button type="button" id="all-present" class="btn btn-soft btn-sm">Semua hadir</button>
                <span class="hint !mt-0">H hadir &middot; S sakit &middot; I izin &middot; A alpa</span>
            </div>

            <div class="table-wrap mt-3">
                <table class="table">
                    <thead><tr><th class="w-10">No</th><th>Nama siswa</th><th>Kehadiran</th><th>Catatan</th></tr></thead>
                    <tbody>
                        @forelse ($members as $i => $member)
                            @php $current = old('status.'.$member->id, $records->get($member->id)?->status ?? 'H'); @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="font-semibold">
                                    {{ $member->name }}
                                    @unless ($member->is_active)<span class="badge badge-muted ml-1">Nonaktif</span>@endunless
                                </td>
                                @if ($member->is_active)
                                    <td>
                                        <div class="flex flex-wrap gap-3">
                                            @foreach ($statuses as $code => $name)
                                                <label class="inline-flex items-center gap-1.5 text-sm">
                                                    <input type="radio" name="status[{{ $member->id }}]" value="{{ $code }}" class="h-4 w-4 accent-brand" @checked($current === $code)>
                                                    {{ $code }}
                                                </label>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td><input type="text" name="note[{{ $member->id }}]" maxlength="255" value="{{ old('note.'.$member->id, $records->get($member->id)?->note) }}" class="input !py-1.5" aria-label="Catatan {{ $member->name }}"></td>
                                @else
                                    <td colspan="2" class="text-muted">Tidak diabsen (akun nonaktif).</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary mt-4">Simpan Absensi</button>
        </form>

        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('teacher.attendance.close', $session) }}" data-confirm="Tutup absensi pertemuan ini? Setelah ditutup, hanya admin yang bisa mengoreksi.">
                @csrf
                <button type="submit" class="btn btn-soft">Tutup Absensi</button>
            </form>
            <form method="POST" action="{{ route('teacher.attendance.destroy', $session) }}" data-confirm="Hapus sesi absensi ini beserta isinya?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Hapus Sesi</button>
            </form>
        </div>

        <script>
            document.getElementById('all-present').addEventListener('click', function () {
                document.querySelectorAll('input[type=radio][value=H]').forEach(function (r) { r.checked = true; });
            });
        </script>
    @else
        <div class="card">
            <p class="mb-3 text-sm text-muted">{{ $session->meeting_date->format('d M Y') }}@if ($session->topic) &middot; {{ $session->topic }}@endif</p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th class="w-10">No</th><th>Nama siswa</th><th>Kehadiran</th><th>Catatan</th></tr></thead>
                    <tbody>
                        @forelse ($members as $i => $member)
                            @php $record = $records->get($member->id); @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="font-semibold">{{ $member->name }}</td>
                                <td>
                                    @if ($record)
                                        <span class="badge {{ $badges[$record->status] ?? 'badge-muted' }}">{{ $statuses[$record->status] ?? $record->status }}</span>
                                        @if ($record->corrections_count > 0)
                                            <span class="badge badge-warning ml-1">Dikoreksi admin</span>
                                        @endif
                                    @else
                                        <span class="text-muted">Belum tercatat</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $record?->note }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
'@

Write-ProjectFile 'resources/views/teacher/attendance/recap.blade.php' @'
@extends('layouts.app')

@section('title', 'Rekap Kehadiran')
@section('subtitle', 'Persentase dihitung dari pertemuan yang sudah ditutup.')

@section('content')
    @php $pct = fn ($v) => $v === null ? '-' : number_format((float) $v, 1).'%'; @endphp

    @include('assessment.partials.period')

    @if (! $selected)
        <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
    @else
        <div class="mb-4 flex gap-1 overflow-x-auto">
            @foreach ($labels as $id => $label)
                <a href="{{ route('teacher.attendance.recap', ['period' => $period, 'ta' => $id]) }}" class="tab {{ $id === $selected ? 'tab-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <div class="card">
            <div class="card-head">
                <p class="text-sm text-muted">
                    {{ $sessionCount }} pertemuan ditutup &middot; batas minimal {{ config('attendance.min_percent') }}% &middot; alpa maksimal {{ config('attendance.max_alpha') }}
                </p>
                <a href="{{ route('teacher.attendance.index', ['period' => $period, 'ta' => $selected]) }}" class="btn btn-ghost btn-sm">Daftar pertemuan</a>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th class="text-right">H</th><th class="text-right">S</th><th class="text-right">I</th><th class="text-right">A</th><th class="text-right">Catatan</th><th class="text-right">Kehadiran</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}@unless ($row['is_active'])<span class="badge badge-muted ml-1">Nonaktif</span>@endunless</td>
                                <td class="text-right">{{ $row['h'] }}</td>
                                <td class="text-right">{{ $row['s'] }}</td>
                                <td class="text-right">{{ $row['i'] }}</td>
                                <td class="text-right">{{ $row['a'] }}</td>
                                <td class="text-right text-muted">{{ $row['total'] }}</td>
                                <td class="text-right font-bold">{{ $pct($row['percent']) }}</td>
                                <td>@if ($row['risk'])<span class="badge badge-danger">Berisiko</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
'@

# ---------------------------------------------------------------------------
# View admin
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/admin/attendance/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Absensi')
@section('subtitle', 'Pantau kehadiran semua kelas. Ambang: minimal '.$minPercent.'%, alpa maksimal '.$maxAlpha.'.')

@section('content')
    @php $pct = fn ($v) => $v === null ? '-' : number_format((float) $v, 1).'%'; @endphp

    <div class="card mb-5">
        <form method="GET" action="{{ route('admin.attendance.index') }}" class="flex flex-wrap items-end gap-2">
            <label class="label !mb-0">Tahun ajaran
                <select name="year_id" class="input mt-1.5 !w-36">
                    @foreach ($years as $y)
                        <option value="{{ $y->id }}" @selected((int) $f['year_id'] === (int) $y->id)>{{ $y->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Semester
                <select name="semester" class="input mt-1.5 !w-28">
                    <option value="1" @selected((int) $f['semester'] === 1)>Ganjil</option>
                    <option value="2" @selected((int) $f['semester'] === 2)>Genap</option>
                </select>
            </label>
            <label class="label !mb-0">Kelas
                <select name="class_id" class="input mt-1.5 !w-32">
                    <option value="">Semua</option>
                    @foreach ($classes as $c)
                        <option value="{{ $c->id }}" @selected((int) $f['class_id'] === (int) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Mapel
                <select name="subject_id" class="input mt-1.5 !w-40">
                    <option value="">Semua</option>
                    @foreach ($subjects as $s)
                        <option value="{{ $s->id }}" @selected((int) $f['subject_id'] === (int) $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Siswa
                <input type="text" name="q" value="{{ $f['q'] }}" placeholder="Nama atau email" class="input mt-1.5 !w-40">
            </label>
            <label class="label !mb-0">Dari
                <input type="date" name="from" value="{{ $f['from'] }}" class="input mt-1.5 !w-40">
            </label>
            <label class="label !mb-0">Sampai
                <input type="date" name="to" value="{{ $f['to'] }}" class="input mt-1.5 !w-40">
            </label>
            <button type="submit" class="btn btn-soft">Terapkan</button>
            <a href="{{ route('admin.attendance.index') }}" class="btn btn-ghost">Reset</a>
            <a href="{{ route('admin.attendance.export', request()->query()) }}" class="btn btn-primary">Ekspor CSV</a>
            <a href="{{ route('admin.attendance.corrections') }}" class="btn btn-ghost">Riwayat koreksi</a>
        </form>
    </div>

    <div class="card mb-5">
        <div class="card-head">
            <div>
                <h3 class="card-title">Siswa berisiko</h3>
                <p class="hint">Kehadiran di bawah {{ $minPercent }}% atau alpa lebih dari {{ $maxAlpha }} kali, sesuai filter di atas.</p>
            </div>
            <span class="badge {{ $risk->isEmpty() ? 'badge-success' : 'badge-danger' }}">{{ $risk->count() }} siswa</span>
        </div>

        @forelse ($risk as $r)
            <div class="list-row">
                <div>
                    <div class="font-semibold">{{ $r['name'] }} <span class="text-muted">&middot; {{ $r['class'] }}</span></div>
                    <div class="text-[13px] text-muted">Kehadiran {{ $pct($r['percent']) }} &middot; Alpa {{ $r['a'] }} &middot; Sakit {{ $r['s'] }} &middot; Izin {{ $r['i'] }}</div>
                </div>
                @if ($yearActive)
                    <a href="{{ $r['warn_url'] }}" class="btn btn-soft btn-sm">Beri peringatan</a>
                @endif
            </div>
        @empty
            <p class="empty">Tidak ada siswa berisiko.</p>
        @endforelse
    </div>

    <div class="card mb-5">
        <h3 class="card-title mb-3">Rekap per kelas</h3>
        @if ($byClass->isEmpty())
            <p class="empty">Belum ada absensi tertutup pada filter ini.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kelas</th><th class="text-right">Siswa</th><th class="text-right">Catatan</th><th class="text-right">Kehadiran</th><th class="text-right">Berisiko</th></tr></thead>
                    <tbody>
                        @foreach ($byClass as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}</td>
                                <td class="text-right">{{ $row['students'] }}</td>
                                <td class="text-right text-muted">{{ $row['total'] }}</td>
                                <td class="text-right font-bold">{{ $pct($row['percent']) }}</td>
                                <td class="text-right">{{ $row['risk'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card mb-5">
        <h3 class="card-title mb-3">Rekap per siswa ({{ $students->total() }})</h3>
        @if ($students->isEmpty())
            <p class="empty">Belum ada data.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Siswa</th><th>Kelas</th><th class="text-right">H</th><th class="text-right">S</th><th class="text-right">I</th><th class="text-right">A</th><th class="text-right">Kehadiran</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($students as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}<div class="text-[12.5px] font-normal text-muted">{{ $row['email'] }}</div></td>
                                <td class="text-muted">{{ $row['class'] }}</td>
                                <td class="text-right">{{ $row['h'] }}</td>
                                <td class="text-right">{{ $row['s'] }}</td>
                                <td class="text-right">{{ $row['i'] }}</td>
                                <td class="text-right">{{ $row['a'] }}</td>
                                <td class="text-right font-bold">{{ $pct($row['percent']) }}</td>
                                <td>@if ($row['risk'])<span class="badge badge-danger">Berisiko</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $students->links() }}</div>
        @endif
    </div>

    <div class="card">
        <h3 class="card-title mb-3">Sesi absensi ({{ $sessions->total() }})</h3>
        @if ($sessions->isEmpty())
            <p class="empty">Belum ada sesi absensi pada filter ini.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Kelas</th><th>Mapel</th><th>Pertemuan</th><th>Status</th><th class="text-right">Catatan</th><th class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        @foreach ($sessions as $s)
                            <tr>
                                <td class="whitespace-nowrap">{{ $s->meeting_date->format('d M Y') }}</td>
                                <td>{{ $s->teachingAssignment->classroom->name }}</td>
                                <td>{{ $s->teachingAssignment->subject->name }}</td>
                                <td>{{ $s->meeting_number }}</td>
                                <td>
                                    <span class="badge {{ $s->is_closed ? 'badge-success' : 'badge-warning' }}">{{ $s->is_closed ? 'Ditutup' : 'Terbuka' }}</span>
                                    @if ($s->corrected_count > 0)<span class="badge badge-warning ml-1">Dikoreksi admin</span>@endif
                                </td>
                                <td class="text-right text-muted">{{ $s->records_count }}</td>
                                <td class="text-right"><a href="{{ route('admin.attendance.show', $s) }}" class="btn btn-soft btn-sm">{{ $s->is_closed ? 'Lihat dan koreksi' : 'Lihat' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $sessions->links() }}</div>
        @endif
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/admin/attendance/show.blade.php' @'
@extends('layouts.app')

@section('title', 'Absensi Pertemuan '.$session->meeting_number)
@section('subtitle', $ta->subject->name.' | '.$ta->classroom->name.' | '.$session->meeting_date->format('d M Y'))

@section('content')
    @php
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('admin.attendance.index') }}" class="btn btn-ghost btn-sm">&larr; Daftar absensi</a>
        <div class="flex items-center gap-2">
            <span class="text-sm text-muted">Guru: {{ $ta->teacher->name }}</span>
            <span class="badge {{ $session->is_closed ? 'badge-success' : 'badge-warning' }}">{{ $session->is_closed ? 'Ditutup' : 'Terbuka' }}</span>
        </div>
    </div>

    @unless ($session->is_closed)
        <div class="notice notice-warning">Sesi ini masih terbuka dan diisi oleh guru. Koreksi admin hanya untuk sesi yang sudah ditutup.</div>
    @endunless

    <div class="grid gap-5 lg:grid-cols-5">
        <div class="card self-start lg:col-span-3">
            <h3 class="card-title mb-3">Kehadiran siswa</h3>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th>Status</th><th>Catatan</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($members as $member)
                            @php $record = $records->get($member->id); @endphp
                            <tr>
                                <td class="font-semibold">{{ $member->name }}</td>
                                <td>
                                    @if ($record)
                                        <span class="badge {{ $badges[$record->status] ?? 'badge-muted' }}">{{ $statuses[$record->status] ?? $record->status }}</span>
                                        @if ($record->corrections_count > 0)<span class="badge badge-warning ml-1">Dikoreksi admin</span>@endif
                                    @else
                                        <span class="text-muted">Belum tercatat</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $record?->note }}</td>
                                <td class="text-right">
                                    @if ($session->is_closed)
                                        <a href="{{ route('admin.attendance.show', [$session, 'student' => $member->id]) }}#koreksi" class="btn btn-ghost btn-sm">Koreksi</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($session->is_closed)
            <form id="koreksi" method="POST" action="{{ route('admin.attendance.correct', $session) }}" class="card space-y-4 self-start lg:col-span-2"
                  data-confirm="Simpan koreksi ini? Koreksi tercatat permanen di riwayat audit.">
                @csrf
                <h3 class="card-title">Koreksi absensi</h3>
                <p class="hint !mt-0">Persetujuan dilakukan di luar sistem. Catat siapa yang menyetujui dan nomor atau tanggal berita acaranya.</p>

                <div>
                    <label class="label">Siswa</label>
                    <select name="student_id" class="input" required>
                        <option value="">Pilih siswa</option>
                        @foreach ($members as $member)
                            @php $record = $records->get($member->id); @endphp
                            <option value="{{ $member->id }}" @selected((int) old('student_id', $selected) === (int) $member->id)>{{ $member->name }} ({{ $record ? ($statuses[$record->status] ?? $record->status) : 'belum tercatat' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label">Status baru</label>
                    <select name="new_status" class="input" required>
                        @foreach ($statuses as $code => $name)
                            <option value="{{ $code }}" @selected(old('new_status') === $code)>{{ $code }} - {{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label">Catatan (opsional)</label>
                    <input type="text" name="note" maxlength="255" value="{{ old('note') }}" class="input">
                </div>
                <div>
                    <label class="label">Alasan koreksi</label>
                    <textarea name="reason" rows="3" maxlength="1000" class="input" required>{{ old('reason') }}</textarea>
                </div>
                <div>
                    <label class="label">Nama penyetuju</label>
                    <input type="text" name="approved_by_name" maxlength="150" value="{{ old('approved_by_name') }}" class="input" required>
                </div>
                <div>
                    <label class="label">Referensi persetujuan offline</label>
                    <input type="text" name="approval_reference" maxlength="255" value="{{ old('approval_reference') }}" class="input" placeholder="Nomor atau tanggal berita acara" required>
                </div>
                <button type="submit" class="btn btn-primary w-full">Simpan Koreksi</button>
            </form>
        @endif
    </div>

    <div class="card mt-5">
        <h3 class="card-title mb-3">Riwayat koreksi sesi ini</h3>
        @forelse ($corrections as $c)
            <div class="list-row items-start">
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">
                        {{ $c->student->name }}:
                        <span class="badge {{ $badges[$c->old_status] ?? 'badge-muted' }}">{{ $c->old_status ? ($statuses[$c->old_status] ?? $c->old_status) : 'Belum tercatat' }}</span>
                        &rarr;
                        <span class="badge {{ $badges[$c->new_status] ?? 'badge-muted' }}">{{ $statuses[$c->new_status] ?? $c->new_status }}</span>
                    </div>
                    <p class="mt-1 text-sm">{{ $c->reason }}</p>
                    <p class="mt-1 text-[12.5px] text-muted">Disetujui {{ $c->approved_by_name }} &middot; {{ $c->approval_reference }} &middot; dicatat {{ $c->corrector?->name ?? '-' }} &middot; {{ $c->created_at->format('d M Y H:i') }}</p>
                </div>
            </div>
        @empty
            <p class="empty">Belum ada koreksi pada sesi ini.</p>
        @endforelse
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/admin/attendance/corrections.blade.php' @'
@extends('layouts.app')

@section('title', 'Riwayat Koreksi Absensi')
@section('subtitle', 'Catatan audit semua koreksi. Tidak bisa diubah atau dihapus.')

@section('content')
    @php
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    <a href="{{ route('admin.attendance.index') }}" class="btn btn-ghost btn-sm mb-4">&larr; Daftar absensi</a>

    <div class="card">
        @if ($corrections->isEmpty())
            <p class="empty">Belum ada koreksi absensi.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Siswa</th><th>Sesi</th><th>Perubahan</th><th>Alasan</th><th>Penyetuju</th><th>Dicatat oleh</th></tr></thead>
                    <tbody>
                        @foreach ($corrections as $c)
                            @php $session = $c->record?->session; $ta = $session?->teachingAssignment; @endphp
                            <tr>
                                <td class="whitespace-nowrap text-muted">{{ $c->created_at->format('d M Y H:i') }}</td>
                                <td class="font-semibold">{{ $c->student->name }}</td>
                                <td>
                                    @if ($session)
                                        <a href="{{ route('admin.attendance.show', $session) }}" class="font-semibold text-brand hover:underline">{{ $ta->subject->name }} {{ $ta->classroom->name }} #{{ $session->meeting_number }}</a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="badge {{ $badges[$c->old_status] ?? 'badge-muted' }}">{{ $c->old_status ? ($statuses[$c->old_status] ?? $c->old_status) : 'Belum tercatat' }}</span>
                                    &rarr;
                                    <span class="badge {{ $badges[$c->new_status] ?? 'badge-muted' }}">{{ $statuses[$c->new_status] ?? $c->new_status }}</span>
                                </td>
                                <td class="max-w-xs text-muted">{{ $c->reason }}</td>
                                <td class="text-muted">{{ $c->approved_by_name }}<div class="text-[12.5px]">{{ $c->approval_reference }}</div></td>
                                <td class="text-muted">{{ $c->corrector?->name ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $corrections->links() }}</div>
        @endif
    </div>
@endsection
'@

# ---------------------------------------------------------------------------
# View siswa
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/student/attendance/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Absensi Saya')
@section('subtitle', 'Rekap kehadiran dari pertemuan yang sudah ditutup guru.')

@section('content')
    @php
        $pct = fn ($v) => $v === null ? '-' : number_format((float) $v, 1).'%';
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
    @endphp

    @include('assessment.partials.period')

    @if ($overall['risk'])
        <div class="notice notice-warning" role="alert">
            Kehadiranmu di bawah batas minimal {{ $minPercent }}% atau alpamu lebih dari {{ $maxAlpha }} kali. Segera bicarakan dengan wali kelas atau gurumu.
        </div>
    @endif

    <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="stat"><div class="stat-label">Kehadiran keseluruhan</div><div class="stat-value">{{ $pct($overall['percent']) }}</div></div>
        @foreach (['h' => 'Hadir', 's' => 'Sakit', 'i' => 'Izin', 'a' => 'Alpa'] as $key => $name)
            <div class="stat"><div class="stat-label">{{ $name }}</div><div class="stat-value">{{ $overall[$key] }}</div></div>
        @endforeach
    </div>

    <div class="space-y-4">
        @forelse ($subjects as $subject)
            @php $sum = $subject['sum']; @endphp
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ $subject['label'] }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($sum['risk'])<span class="badge badge-danger">Di bawah batas</span>@endif
                        <span class="badge badge-primary text-sm">Kehadiran {{ $pct($sum['percent']) }}</span>
                    </div>
                </div>
                <p class="text-sm text-muted">Hadir {{ $sum['h'] }} &middot; Sakit {{ $sum['s'] }} &middot; Izin {{ $sum['i'] }} &middot; Alpa {{ $sum['a'] }} dari {{ $sum['total'] }} pertemuan</p>

                @if ($subject['meetings']->isNotEmpty())
                    <details class="mt-3 text-sm">
                        <summary class="cursor-pointer font-semibold text-brand">Rincian per pertemuan</summary>
                        <table class="table mt-2">
                            <tbody>
                                @foreach ($subject['meetings'] as $m)
                                    <tr>
                                        <td class="text-muted">Pertemuan {{ $m->meeting_number }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($m->meeting_date)->format('d M Y') }}@if ($m->topic) <span class="text-muted">&middot; {{ $m->topic }}</span>@endif</td>
                                        <td>
                                            <span class="badge {{ $badges[$m->status] ?? 'badge-muted' }}">{{ $statuses[$m->status] ?? $m->status }}</span>
                                            @if ($m->corrected)<span class="badge badge-warning ml-1">Dikoreksi admin</span>@endif
                                        </td>
                                        <td class="text-muted">{{ $m->note }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </div>
        @empty
            <div class="card"><p class="empty">Belum ada data absensi. Kamu belum terdaftar di kelas mana pun.</p></div>
        @endforelse
    </div>
@endsection
'@

# ---------------------------------------------------------------------------
# README
# ---------------------------------------------------------------------------

Write-ProjectFile 'README.md' @'
# LearnHub - E-Learning SMA

Aplikasi e-learning SMA berbasis Laravel 13 (PHP 8.4, Blade, Tailwind CSS 4).
Tiga peran: **admin**, **guru**, **siswa**.

## Menjalankan

```bash
composer install
copy .env.example .env      # lalu atur DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan key:generate
php artisan migrate --force
php artisan db:seed         # hanya untuk data contoh
npm install
npm run build
php artisan serve
```

Akun contoh (password `password`): `admin@sekolah.test`, `guru@sekolah.test`, `siswa@sekolah.test`.

Pastikan di `.env`: `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=id`, `APP_FAKER_LOCALE=id_ID`.

## Scheduler (wajib untuk quiz)

Quiz yang waktunya habis ditutup otomatis oleh perintah `quizzes:finalize-expired` setiap menit.

- Development: `php artisan schedule:work`
- Windows/XAMPP: Task Scheduler, jalankan tiap 1 menit `php.exe artisan schedule:run` (Start in: folder proyek)
- Linux: `* * * * * cd /path/proyek && php artisan schedule:run >> /dev/null 2>&1`

## Fitur utama

- **Admin**: pengguna (import guru dan siswa dari daftar "Nama, email"), mapel, tahun ajaran, kelas, penempatan siswa, penugasan guru, tutup semester, kenaikan kelas, pemantauan kelengkapan nilai, absensi (rekap, ekspor, koreksi), peringatan siswa, pemberitahuan.
- **Guru**: materi (berkas atau YouTube), absensi per pertemuan, tugas, quiz (pilihan ganda dan essay), bobot nilai, rekap nilai dengan UTS/UAS, checklist kelengkapan nilai, pemberitahuan.
- **Siswa**: materi, tugas, quiz (sekali kerja, ada timer), nilai per periode, absensi sendiri, peringatan dari admin, pemberitahuan.

## Pemberitahuan

Ikon lonceng di header dan menu Pemberitahuan tersedia untuk semua role. Pemberitahuan bisa ditandai dibaca satu per satu atau sekaligus.

## Kelengkapan nilai dan kenaikan kelas

Satu penugasan mengajar dianggap **lengkap** bila:

1. bobot nilai sudah disimpan dan totalnya 100%,
2. semua siswa aktif punya nilai UTS dan UAS,
3. tidak ada pengumpulan tugas terpublikasi yang belum dinilai,
4. tidak ada essay quiz yang belum dinilai,
5. tidak ada percobaan quiz kedaluwarsa yang belum ditutup.

- **Dashboard admin** menampilkan kartu Kelengkapan Nilai (jumlah lengkap, rincian masalah per guru dan mapel). Tombol **Ingatkan** mengirim pemberitahuan ke guru; guru yang sama tidak bisa diingatkan lagi dalam 12 jam.
- **Dashboard guru** menampilkan banner pengingat dari admin dan checklist kelengkapan dengan tautan langsung ke halaman yang perlu diselesaikan.
- **Kenaikan Kelas** dikunci selama masih ada penugasan yang belum lengkap (pemeriksaan juga dilakukan di server). Menu Semester hanya menampilkan peringatan dan tidak memblokir penutupan semester ganjil.

## Peringatan siswa

Menu admin **Peringatan Siswa** (kelompok Kesiswaan).

- **Membuat**: pilih kelas tahun ajaran aktif dulu, lalu siswa, kategori (akademik, absensi, disiplin, lainnya), tingkat (1 ringan, 2 sedang, 3 berat), dan isi peringatan. Siswa otomatis menerima pemberitahuan. Form bisa diisi otomatis lewat alamat `admin/warnings/create?student_id=..&category=..&level=..&message=..`.
- **Memantau**: daftar dengan filter siswa, kelas, kategori, tingkat, dan status. Halaman riwayat per siswa memuat semua peringatan beserta status baca dan pencabutan.
- **Mencabut**: peringatan tidak bisa dihapus. Admin hanya bisa mencabut dengan alasan; peringatan tetap tersimpan di riwayat dan siswa menerima pemberitahuan pencabutan.
- **Siswa** melihat peringatan aktif di dashboard dan di menu Peringatan Saya, lalu menekan "Saya sudah membaca" sebagai tanda terima.

## Absensi

- **Guru** (menu Absensi): buat sesi per pertemuan (nomor, tanggal, topik), isi status tiap siswa (H hadir, S sakit, I izin, A alpa; tombol "Semua hadir"), simpan, lalu **Tutup Absensi**. Setelah ditutup guru tidak bisa mengubah atau menghapus. Periode arsip hanya bisa dilihat. Rekap kehadiran per kelas dan mapel tersedia di tombol Rekap kehadiran.
- **Admin** (menu Absensi, kelompok Kesiswaan): lihat semua data dengan filter tahun ajaran, semester, kelas, mapel, siswa, dan rentang tanggal; rekap per kelas dan per siswa; **Ekspor CSV** (UTF-8 dengan BOM, pemisah titik koma, cocok dibuka di Excel). Panel **Siswa berisiko** menampilkan siswa dengan kehadiran di bawah ambang atau alpa melebihi batas, dengan tombol **Beri peringatan** yang membuka form peringatan terisi otomatis (kategori absensi).
- **Koreksi admin**: hanya untuk sesi yang sudah ditutup, lewat form yang mewajibkan alasan, nama penyetuju, dan referensi persetujuan offline (nomor atau tanggal berita acara). Sistem tidak punya alur persetujuan online: persetujuan terjadi di luar sistem dan admin hanya mencatatnya. Setiap koreksi tersimpan permanen di riwayat (menu Riwayat koreksi), dan catatan yang pernah dikoreksi diberi badge "Dikoreksi admin".
- **Siswa** (menu Absensi Saya): persentase per mapel, rincian per pertemuan, peringatan visual bila di bawah ambang, serta ringkasan di dashboard.
- Persentase hanya dihitung dari pertemuan yang sudah ditutup. Ambang diatur di `config/attendance.php` atau `.env`: `ATTENDANCE_MIN_PERCENT` (bawaan 75) dan `ATTENDANCE_MAX_ALPHA` (bawaan 3).

## Catatan penting

- **Berkas privat**: materi, lampiran tugas, dan jawaban siswa disimpan di `storage/app/private` dan hanya bisa diunduh setelah login dengan hak akses yang sesuai. Bila memiliki materi lama dari versi sebelumnya, jalankan sekali: `php artisan materials:move-to-private` (tambahkan `--dry-run` untuk simulasi).
- **Bobot nilai**: total empat komponen (Tugas, Quiz, UTS, UAS) harus 100%. Opsi "hitung 0" membuat tugas yang lewat batas tanpa pengumpulan dan quiz yang tertutup tanpa dikerjakan dihitung 0. Nilai akhir bertanda "Belum lengkap" bila ada komponen berbobot yang kosong.
- **Periode arsip**: data semester atau tahun ajaran lama hanya bisa dilihat. Quiz, bobot, absensi, dan konten periode arsip tidak bisa diubah.
- **Unique index**: satu kelas hanya punya satu guru untuk satu mapel per semester (database ikut menjaga ini).

## Tes

```bash
php artisan test
```

Tes memakai SQLite in-memory, jadi ekstensi PHP `pdo_sqlite` dan `sqlite3` harus aktif.
'@

# ---------------------------------------------------------------------------
# Tes
# ---------------------------------------------------------------------------

Write-ProjectFile 'tests/Feature/AttendanceTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassMember;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** Penugasan pertama: Matematika X-1 milik guru contoh (semester 1, periode berjalan). */
    private function ta(): TeachingAssignment
    {
        return TeachingAssignment::orderBy('id')->firstOrFail();
    }

    private function siswaIds(): array
    {
        return ClassMember::where('class_id', $this->ta()->class_id)->pluck('student_id')->map(fn ($v) => (int) $v)->all();
    }

    private function sesi(bool $tutup, array $status = [], int $nomor = 1): AttendanceSession
    {
        $guru = $this->user('guru@sekolah.test');

        $session = AttendanceSession::create([
            'teaching_assignment_id' => $this->ta()->id,
            'meeting_number' => $nomor,
            'meeting_date' => now()->toDateString(),
            'topic' => 'Pengantar',
            'closed_at' => $tutup ? now() : null,
            'closed_by' => $tutup ? $guru->id : null,
        ]);

        foreach ($this->siswaIds() as $id) {
            AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'student_id' => $id,
                'status' => $status[$id] ?? 'H',
                'recorded_by' => $guru->id,
            ]);
        }

        return $session;
    }

    public function test_guru_membuat_sesi_menyimpan_dan_menutup(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($guru)->post(route('teacher.attendance.store'), [
            'teaching_assignment_id' => $this->ta()->id,
            'meeting_number' => 1,
            'meeting_date' => now()->toDateString(),
            'topic' => 'Bab 1',
        ])->assertSessionHasNoErrors();

        $session = AttendanceSession::firstOrFail();

        $this->actingAs($guru)->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertSee('Semua hadir')->assertSee('Simpan Absensi');

        // Belum disimpan: belum boleh ditutup.
        $this->actingAs($guru)->post(route('teacher.attendance.close', $session))->assertSessionHas('error');
        $this->assertNull($session->fresh()->closed_at);

        $status = array_fill_keys($this->siswaIds(), 'H');
        $status[$budi->id] = 'A';

        $this->actingAs($guru)->put(route('teacher.attendance.save', $session), [
            'meeting_date' => now()->toDateString(),
            'topic' => 'Bab 1 revisi',
            'status' => $status,
            'note' => [$budi->id => 'Tanpa kabar'],
        ])->assertSessionHas('success');

        $this->assertSame(5, AttendanceRecord::count());
        $this->assertDatabaseHas('attendance_records', ['student_id' => $budi->id, 'status' => 'A', 'note' => 'Tanpa kabar']);
        $this->assertSame('Bab 1 revisi', $session->fresh()->topic);

        $this->actingAs($guru)->post(route('teacher.attendance.close', $session))->assertSessionHas('success');
        $this->assertNotNull($session->fresh()->closed_at);
        $this->assertSame($guru->id, (int) $session->fresh()->closed_by);
    }

    public function test_nomor_pertemuan_harus_unik(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $payload = ['teaching_assignment_id' => $this->ta()->id, 'meeting_number' => 1, 'meeting_date' => now()->toDateString()];

        $this->actingAs($guru)->post(route('teacher.attendance.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($guru)->post(route('teacher.attendance.store'), $payload)->assertSessionHasErrors('meeting_number');

        $this->assertSame(1, AttendanceSession::count());
    }

    public function test_guru_tidak_bisa_mengubah_setelah_ditutup(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $session = $this->sesi(true);

        $this->actingAs($guru)->put(route('teacher.attendance.save', $session), [
            'status' => array_fill_keys($this->siswaIds(), 'A'),
        ])->assertSessionHas('error');

        $this->assertSame(0, AttendanceRecord::where('status', 'A')->count());

        $this->actingAs($guru)->delete(route('teacher.attendance.destroy', $session))->assertSessionHas('error');
        $this->assertSame(1, AttendanceSession::count());

        $this->actingAs($guru)->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertDontSee('Simpan Absensi');
    }

    public function test_guru_lain_tidak_bisa_membuka_sesi(): void
    {
        $session = $this->sesi(false);
        $lain = User::create(['name' => 'Guru Lain', 'email' => 'lain@sekolah.test', 'role' => 'guru', 'is_active' => true, 'password' => 'rahasia123']);

        $this->actingAs($lain)->get(route('teacher.attendance.show', $session))->assertForbidden();
        $this->actingAs($lain)->put(route('teacher.attendance.save', $session), [])->assertForbidden();
    }

    public function test_periode_arsip_hanya_baca(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $session = $this->sesi(false);
        AttendanceRecord::query()->delete();

        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);

        $this->actingAs($guru)->put(route('teacher.attendance.save', $session), [
            'status' => array_fill_keys($this->siswaIds(), 'A'),
        ])->assertSessionHas('error');
        $this->assertSame(0, AttendanceRecord::count());

        $this->actingAs($guru)->post(route('teacher.attendance.store'), [
            'teaching_assignment_id' => $this->ta()->id,
            'meeting_number' => 2,
            'meeting_date' => now()->toDateString(),
        ])->assertSessionHasErrors('teaching_assignment_id');

        $this->actingAs($guru)->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertDontSee('Simpan Absensi');
        $this->actingAs($guru)->get(route('teacher.attendance.index'))->assertOk();
    }

    public function test_rekap_guru_dan_persentase(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->sesi(true, [$budi->id => 'A'], 1);
        $this->sesi(true, [], 2);

        $this->actingAs($guru)->get(route('teacher.attendance.recap'))
            ->assertOk()->assertSee('Budi Santoso')->assertSee('50.0%')->assertSee('Berisiko');
    }

    public function test_koreksi_admin_wajib_alasan_dan_persetujuan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $session = $this->sesi(true, [$budi->id => 'A']);

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id, 'new_status' => 'S',
        ])->assertSessionHasErrors(['reason', 'approved_by_name', 'approval_reference']);

        $this->assertSame(0, AttendanceCorrection::count());

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id,
            'new_status' => 'S',
            'reason' => 'Surat dokter diterima belakangan.',
            'approved_by_name' => 'Kepala Sekolah',
            'approval_reference' => 'BA/012/2026',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('attendance_records', ['attendance_session_id' => $session->id, 'student_id' => $budi->id, 'status' => 'S']);

        $correction = AttendanceCorrection::firstOrFail();
        $this->assertSame('A', $correction->old_status);
        $this->assertSame('S', $correction->new_status);
        $this->assertSame('Kepala Sekolah', $correction->approved_by_name);
        $this->assertSame('BA/012/2026', $correction->approval_reference);
        $this->assertSame($admin->id, (int) $correction->corrected_by);

        $this->actingAs($admin)->get(route('admin.attendance.show', $session))
            ->assertOk()->assertSee('Dikoreksi admin')->assertSee('Surat dokter diterima belakangan.');
        $this->actingAs($admin)->get(route('admin.attendance.corrections'))
            ->assertOk()->assertSee('BA/012/2026');

        // Status yang sama ditolak.
        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id, 'new_status' => 'S',
            'reason' => 'Ulang', 'approved_by_name' => 'X', 'approval_reference' => 'Y',
        ])->assertSessionHas('error');
        $this->assertSame(1, AttendanceCorrection::count());

        // Guru melihat badge pada sesi tertutup.
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.attendance.show', $session))
            ->assertOk()->assertSee('Dikoreksi admin');
    }

    public function test_koreksi_hanya_untuk_sesi_tertutup_dan_admin(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $terbuka = $this->sesi(false);
        $payload = [
            'student_id' => $budi->id, 'new_status' => 'S',
            'reason' => 'Uji', 'approved_by_name' => 'KS', 'approval_reference' => 'BA/1',
        ];

        $this->actingAs($admin)->post(route('admin.attendance.correct', $terbuka), $payload)->assertSessionHas('error');
        $this->assertSame(0, AttendanceCorrection::count());

        $tertutup = $this->sesi(true, [], 2);
        $this->actingAs($guru)->post(route('admin.attendance.correct', $tertutup), $payload)->assertForbidden();
        $this->actingAs($guru)->get(route('admin.attendance.index'))->assertForbidden();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('admin.attendance.corrections'))->assertForbidden();
    }

    public function test_koreksi_untuk_siswa_yang_belum_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $eko = $this->user('eko@sekolah.test');
        $session = $this->sesi(true);
        AttendanceRecord::where('student_id', $eko->id)->delete();

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $eko->id, 'new_status' => 'H',
            'reason' => 'Terlewat dicatat guru.', 'approved_by_name' => 'Wakasek', 'approval_reference' => 'BA/7',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('attendance_records', ['student_id' => $eko->id, 'status' => 'H']);
        $this->assertNull(AttendanceCorrection::firstOrFail()->old_status);
    }

    public function test_siswa_melihat_rekap_dan_peringatan_visual(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->sesi(true, [$siswa->id => 'A']);

        $this->actingAs($siswa)->get(route('student.attendance.index'))
            ->assertOk()->assertSee('Matematika')->assertSee('0.0%')->assertSee('di bawah batas minimal');

        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()->assertSee('Kehadiran semester ini');

        $this->actingAs($budi)->get(route('student.attendance.index'))
            ->assertOk()->assertSee('100.0%')->assertDontSee('di bawah batas minimal');

        $this->actingAs($this->user('guru@sekolah.test'))->get(route('student.attendance.index'))->assertForbidden();
    }

    public function test_panel_siswa_berisiko_dan_tautan_peringatan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->sesi(true, [$siswa->id => 'A']);

        $this->actingAs($admin)->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('Siswa berisiko')
            ->assertSee('Siswa Contoh')
            ->assertSee('Beri peringatan')
            ->assertSee('category=absensi', false);

        $this->actingAs($admin)->get(route('admin.warnings.create', [
            'student_id' => $siswa->id, 'category' => 'absensi', 'level' => 1, 'message' => 'Kehadiran rendah.',
        ]))->assertOk()->assertSee('Kehadiran rendah.')->assertSee('Isi peringatan untuk kelas X-1');
    }

    public function test_filter_admin_dan_ekspor_csv(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->sesi(true, [$budi->id => 'A']);

        $this->actingAs($admin)->get(route('admin.attendance.index', ['q' => 'Budi']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');

        $this->actingAs($admin)->get(route('admin.attendance.index', ['from' => '2000-01-01', 'to' => '2000-12-31']))
            ->assertOk()->assertSee('Belum ada data');

        $response = $this->actingAs($admin)->get(route('admin.attendance.export'));
        $response->assertOk();
        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('Budi Santoso', $content);
        $this->assertStringContainsString('Alpa', $content);
        $this->assertStringContainsString('Tahun ajaran', $content);

        $this->actingAs($this->user('guru@sekolah.test'))->get(route('admin.attendance.export'))->assertForbidden();
    }

    public function test_halaman_absensi_terbuka_untuk_semua_role(): void
    {
        $session = $this->sesi(true);

        $this->actingAs($this->user('admin@sekolah.test'))->get(route('admin.attendance.index'))->assertOk();
        $this->actingAs($this->user('admin@sekolah.test'))->get(route('admin.attendance.show', $session))->assertOk();
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.attendance.index'))->assertOk();
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.attendance.recap'))->assertOk();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('student.attendance.index'))->assertOk();
    }
}
'@

# ---------------------------------------------------------------------------
# Perintah penutup
# ---------------------------------------------------------------------------

Write-Host '=== Menjalankan perintah proyek ===' -ForegroundColor Green

Invoke-Step 'composer dump-autoload' { composer dump-autoload }

if (-not $Yes) {
    Write-Host ''
    Write-Host 'Fase ini menjalankan 3 migration baru (attendance_sessions, attendance_records, attendance_corrections).' -ForegroundColor Yellow
    $answer = Read-Host 'Sudah backup database? Ketik Y untuk lanjut migrate'
    if ($answer -notin @('y', 'Y')) {
        throw 'Dihentikan sebelum migrate. File sudah tertulis; backup database lalu jalankan: php artisan migrate --force'
    }
}

Invoke-Step 'php artisan migrate --force' { php artisan migrate --force }
Invoke-Step 'php artisan optimize:clear' { php artisan optimize:clear }

if (-not $SkipBuild) {
    Invoke-Step 'npm run build' { npm run build }
} else {
    Write-Host 'SKIP npm run build (-SkipBuild)'
}

if (-not $SkipTests) {
    Invoke-Step 'php artisan test' { php artisan test }
} else {
    Write-Host 'SKIP php artisan test (-SkipTests)'
}

Write-Host ''
Write-Host '=== FASE 4 SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'CATATAN:' -ForegroundColor Yellow
Write-Host '  - .env tidak disentuh. Opsional: ATTENDANCE_MIN_PERCENT=75 dan ATTENDANCE_MAX_ALPHA=3 untuk mengubah ambang.'
Write-Host '  - Menu baru: Absensi (guru), Absensi (admin, kelompok Kesiswaan), Absensi Saya (siswa).'
Write-Host '  - Koreksi absensi hanya untuk sesi yang sudah ditutup guru dan wajib mencatat alasan, penyetuju, dan referensi offline.'
Write-Host '  - FASE 5 (prioritas 2) memakai tabel audit_logs untuk mencatat koreksi absensi dan aksi sensitif lain.'