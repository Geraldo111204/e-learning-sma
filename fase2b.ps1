<#
  FASE 2b - F1 gerbang kelengkapan nilai + pengingat guru (B13)
  Bergantung pada FASE 2a (tabel notices, model Notice, NoticeController).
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

if (-not (Test-Path 'app/Models/Notice.php')) {
    throw 'app/Models/Notice.php tidak ditemukan. Jalankan FASE 2a dulu.'
}

$root = (Get-Location).Path
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
$backupRoot = Join-Path $root ('_backup_fase2b_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

Write-Host '=== FASE 2b: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# Sumber kebenaran kelengkapan nilai
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Support/GradeCompleteness.php' @'
<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\ExamScore;
use App\Models\GradingWeight;
use App\Models\Notice;
use App\Models\QuizAttempt;
use App\Models\TeachingAssignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu sumber kebenaran "nilai lengkap" per penugasan mengajar.
 * Lengkap bila: bobot tersimpan (total 100), semua siswa aktif punya UTS dan UAS,
 * tidak ada tugas terpublikasi yang belum dinilai, tidak ada essay belum dinilai,
 * dan tidak ada percobaan quiz kedaluwarsa yang belum ditutup.
 */
class GradeCompleteness
{
    /** Jeda minimal antar pengingat ke guru yang sama (jam). */
    public const REMIND_HOURS = 12;

    /** Jumlah kriteria yang dinilai (untuk persentase). */
    private const CRITERIA = 5;

    /** Laporan untuk tahun ajaran aktif pada semester yang sedang berjalan. */
    public static function forActive(): Collection
    {
        $year = Period::active();

        return $year ? self::forPeriod($year, (int) $year->active_semester) : collect();
    }

    /**
     * Laporan per penugasan mengajar pada satu semester di satu tahun ajaran.
     * Setiap item: ta_id, teacher_id, teacher_name, class_id, class_name, subject_name,
     * students, issues [key, label, count, url], issue_total, complete, percent.
     */
    public static function forPeriod(AcademicYear $year, int $semester, ?int $teacherId = null): Collection
    {
        $tas = TeachingAssignment::query()
            ->where('semester', $semester)
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->whereHas('classroom', fn ($q) => $q->where('academic_year_id', $year->id))
            ->with(['teacher:id,name', 'classroom:id,name,grade_level', 'subject:id,name,code'])
            ->get();

        if ($tas->isEmpty()) {
            return collect();
        }

        $ids = $tas->pluck('id')->all();
        $classIds = $tas->pluck('class_id')->unique()->all();

        // Siswa aktif per kelas.
        $students = DB::table('class_members as cm')
            ->join('users as u', 'u.id', '=', 'cm.student_id')
            ->whereIn('cm.class_id', $classIds)
            ->where('u.is_active', true)
            ->get(['cm.class_id', 'cm.student_id'])
            ->groupBy('class_id')
            ->map(fn ($rows) => $rows->pluck('student_id')->map(fn ($v) => (int) $v)->all());

        $weights = GradingWeight::whereIn('teaching_assignment_id', $ids)->get()->keyBy('teaching_assignment_id');

        $exams = ExamScore::whereIn('teaching_assignment_id', $ids)->get()
            ->groupBy('teaching_assignment_id')
            ->map(fn ($rows) => $rows->keyBy('student_id'));

        $ungraded = DB::table('submissions as s')
            ->join('assignments as a', 'a.id', '=', 's.assignment_id')
            ->whereIn('a.teaching_assignment_id', $ids)
            ->where('a.is_published', true)
            ->whereNull('s.graded_at')
            ->get(['a.teaching_assignment_id as ta', 's.student_id'])
            ->groupBy('ta');

        $essays = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->whereIn('q.teaching_assignment_id', $ids)
            ->whereNotNull('qa.submitted_at')
            ->whereNull('qa.score')
            ->get(['q.teaching_assignment_id as ta', 'qa.student_id'])
            ->groupBy('ta');

        $expired = QuizAttempt::whereNull('submitted_at')
            ->whereHas('quiz', fn ($q) => $q->whereIn('teaching_assignment_id', $ids))
            ->with('quiz')
            ->get()
            ->filter(fn ($attempt) => $attempt->quiz && QuizFinalizer::isExpired($attempt, $attempt->quiz))
            ->groupBy(fn ($attempt) => $attempt->quiz->teaching_assignment_id);

        $countActive = fn ($rows, array $active) => $rows === null
            ? 0
            : $rows->filter(fn ($row) => isset($active[(int) $row->student_id]))->count();

        $reports = $tas->map(function (TeachingAssignment $ta) use ($students, $weights, $exams, $ungraded, $essays, $expired, $countActive) {
            $active = array_flip($students->get($ta->class_id, []));

            $weight = $weights->get($ta->id);
            $weightOk = $weight && ((int) $weight->assignment_weight + (int) $weight->quiz_weight
                + (int) $weight->uts_weight + (int) $weight->uas_weight) === 100;

            $examRows = $exams->get($ta->id, collect());
            $missingExams = 0;
            foreach (array_keys($active) as $studentId) {
                $row = $examRows->get($studentId);
                if (! $row || $row->uts === null || $row->uas === null) {
                    $missingExams++;
                }
            }

            $ungradedCount = $countActive($ungraded->get($ta->id), $active);
            $essayCount = $countActive($essays->get($ta->id), $active);
            $expiredCount = $countActive($expired->get($ta->id), $active);

            $issues = [];

            if (! $weightOk) {
                $issues[] = [
                    'key' => 'weights', 'count' => 1,
                    'label' => 'Bobot nilai belum disimpan (total harus 100%)',
                    'url' => route('teacher.weights.index', [], false),
                ];
            }
            if ($missingExams > 0) {
                $issues[] = [
                    'key' => 'exams', 'count' => $missingExams,
                    'label' => $missingExams . ' siswa belum punya nilai UTS atau UAS',
                    'url' => route('teacher.recap.index', ['ta' => $ta->id], false),
                ];
            }
            if ($ungradedCount > 0) {
                $issues[] = [
                    'key' => 'submissions', 'count' => $ungradedCount,
                    'label' => $ungradedCount . ' pengumpulan tugas belum dinilai',
                    'url' => route('teacher.assignments.index', [], false),
                ];
            }
            if ($essayCount > 0) {
                $issues[] = [
                    'key' => 'essays', 'count' => $essayCount,
                    'label' => $essayCount . ' jawaban quiz essay belum dinilai',
                    'url' => route('teacher.quizzes.index', [], false),
                ];
            }
            if ($expiredCount > 0) {
                $issues[] = [
                    'key' => 'expired', 'count' => $expiredCount,
                    'label' => $expiredCount . ' percobaan quiz kedaluwarsa belum ditutup',
                    'url' => route('teacher.quizzes.index', [], false),
                ];
            }

            return [
                'ta_id' => (int) $ta->id,
                'teacher_id' => (int) $ta->teacher_id,
                'teacher_name' => $ta->teacher->name,
                'class_id' => (int) $ta->class_id,
                'class_name' => $ta->classroom->name,
                'subject_name' => $ta->subject->name,
                'students' => count($active),
                'issues' => $issues,
                'issue_total' => (int) array_sum(array_column($issues, 'count')),
                'complete' => $issues === [],
                'percent' => (int) round(((self::CRITERIA - count($issues)) / self::CRITERIA) * 100),
            ];
        });

        return $reports
            ->sortBy(fn ($r) => sprintf('%s|%s|%s', $r['teacher_name'], $r['class_name'], $r['subject_name']))
            ->values();
    }

    /** Ringkasan: total, lengkap, belum lengkap, ok (semua lengkap), persentase rata-rata. */
    public static function summary(Collection $reports): array
    {
        $total = $reports->count();
        $complete = $reports->where('complete', true)->count();

        return [
            'total' => $total,
            'complete' => $complete,
            'incomplete' => $total - $complete,
            'ok' => $total === $complete,
            'percent' => $total > 0 ? (int) round($reports->avg('percent')) : 100,
        ];
    }

    /** Kelompokkan laporan per guru. */
    public static function byTeacher(Collection $reports): Collection
    {
        return $reports->groupBy('teacher_id')->map(function ($items, $teacherId) {
            $incomplete = $items->where('complete', false);

            return [
                'teacher_id' => (int) $teacherId,
                'teacher_name' => $items->first()['teacher_name'],
                'items' => $items->values(),
                'total' => $items->count(),
                'incomplete' => $incomplete->count(),
                'issue_total' => (int) $incomplete->sum('issue_total'),
                'complete' => $incomplete->isEmpty(),
            ];
        })->sortBy('teacher_name')->values();
    }

    /** Waktu pengingat terakhir per guru: [teacher_id => Carbon]. */
    public static function lastReminders(array $teacherIds): Collection
    {
        if ($teacherIds === []) {
            return collect();
        }

        return Notice::where('type', 'grade_reminder')
            ->whereIn('recipient_id', $teacherIds)
            ->selectRaw('recipient_id, MAX(created_at) as last_at')
            ->groupBy('recipient_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->recipient_id => Carbon::parse($row->last_at)]);
    }

    /** Benar bila pengingat terakhir masih dalam jeda 12 jam. */
    public static function remindedRecently(?Carbon $lastAt): bool
    {
        return $lastAt !== null && $lastAt->gt(now()->subHours(self::REMIND_HOURS));
    }

    /** Paket data siap pakai untuk panel admin (tahun ajaran dan semester aktif). */
    public static function panel(): array
    {
        $reports = self::forActive();
        $groups = self::byTeacher($reports);

        return [
            'reports' => $reports,
            'summary' => self::summary($reports),
            'groups' => $groups,
            'last' => self::lastReminders($groups->pluck('teacher_id')->all()),
        ];
    }

    /** Judul dan isi pemberitahuan untuk satu kelompok guru. */
    public static function reminder(array $group): array
    {
        $lines = [];

        foreach ($group['items'] as $item) {
            if ($item['complete']) {
                continue;
            }

            $lines[] = $item['subject_name'] . ' ' . $item['class_name'] . ':';
            foreach ($item['issues'] as $issue) {
                $lines[] = '- ' . $issue['label'];
            }
        }

        return [
            'title' => 'Lengkapi nilai sebelum akhir semester',
            'body' => "Nilai berikut perlu dilengkapi:\n" . implode("\n", $lines),
        ];
    }

    /** Pesan penolakan kenaikan kelas yang menyebut guru dan mapel yang belum lengkap. */
    public static function blockMessage(Collection $groups): string
    {
        $incomplete = $groups->where('complete', false);

        $parts = $incomplete->take(6)->map(function ($group) {
            $list = collect($group['items'])->where('complete', false)
                ->map(fn ($item) => $item['subject_name'] . ' ' . $item['class_name'])
                ->implode(', ');

            return $group['teacher_name'] . ' (' . $list . ')';
        })->implode('; ');

        $more = $incomplete->count() - 6;

        return 'Kenaikan kelas ditolak, nilai belum lengkap: ' . $parts
            . ($more > 0 ? ' dan ' . $more . ' guru lainnya' : '') . '.';
    }
}
'@

# ---------------------------------------------------------------------------
# Pengingat guru (admin)
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/GradeReminderController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\User;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin mengingatkan guru yang nilainya belum lengkap (maksimal sekali per 12 jam per guru). */
class GradeReminderController extends Controller
{
    public function teacher(Request $request, User $teacher): RedirectResponse
    {
        abort_unless($teacher->role === 'guru', 404);

        $panel = GradeCompleteness::panel();
        $group = $panel['groups']->firstWhere('teacher_id', (int) $teacher->id);

        if (! $group || $group['complete']) {
            return back()->with('error', $teacher->name . ' sudah lengkap, tidak perlu diingatkan.');
        }

        $last = $panel['last']->get((int) $teacher->id);

        if (GradeCompleteness::remindedRecently($last)) {
            return back()->with('error', $teacher->name . ' sudah diingatkan ' . $last->locale('id')->diffForHumans()
                . '. Pengingat baru bisa dikirim setelah ' . GradeCompleteness::REMIND_HOURS . ' jam.');
        }

        $this->send($group, (int) $request->user()->id);

        return back()->with('success', 'Pengingat dikirim ke ' . $teacher->name . '.');
    }

    public function all(Request $request): RedirectResponse
    {
        $panel = GradeCompleteness::panel();
        $incomplete = $panel['groups']->where('complete', false);

        if ($incomplete->isEmpty()) {
            return back()->with('success', 'Semua guru sudah lengkap, tidak ada yang perlu diingatkan.');
        }

        $sent = 0;
        $skipped = 0;

        foreach ($incomplete as $group) {
            if (GradeCompleteness::remindedRecently($panel['last']->get($group['teacher_id']))) {
                $skipped++;
                continue;
            }

            $this->send($group, (int) $request->user()->id);
            $sent++;
        }

        if ($sent === 0) {
            return back()->with('error', 'Semua guru yang belum lengkap sudah diingatkan dalam ' . GradeCompleteness::REMIND_HOURS . ' jam terakhir.');
        }

        return back()->with('success', 'Pengingat dikirim ke ' . $sent . ' guru'
            . ($skipped > 0 ? ', ' . $skipped . ' dilewati karena baru diingatkan' : '') . '.');
    }

    private function send(array $group, int $senderId): void
    {
        $text = GradeCompleteness::reminder($group);
        $year = Period::active();

        Notice::send(
            $group['teacher_id'],
            'grade_reminder',
            $text['title'],
            $text['body'],
            route('guru.dashboard', [], false),
            $senderId,
            [
                'ta' => $group['items']->where('complete', false)->pluck('ta_id')->values()->all(),
                'year_id' => $year?->id,
                'semester' => $year?->active_semester,
            ]
        );
    }
}
'@

Write-ProjectFile 'routes/admin.php' @'
<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\ClassStudentController;
use App\Http\Controllers\Admin\GradeReminderController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\SemesterController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\TeachingAssignmentController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserImportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('semester', [SemesterController::class, 'show'])->name('semester.show');
        Route::post('semester/close', [SemesterController::class, 'close'])->name('semester.close');

        Route::get('promotion', [PromotionController::class, 'show'])->name('promotion.show');
        Route::post('promotion', [PromotionController::class, 'store'])->name('promotion.store');

        // Pengingat kelengkapan nilai ke guru.
        Route::post('reminders/all', [GradeReminderController::class, 'all'])->name('reminders.all');
        Route::post('reminders/teachers/{teacher}', [GradeReminderController::class, 'teacher'])->name('reminders.teacher');

        // Import akun: role guru atau siswa. Alamat lama (tanpa role) diarahkan ke siswa.
        Route::redirect('users/import', '/admin/users/import/siswa');
        Route::get('users/import/{role}', [UserImportController::class, 'create'])
            ->whereIn('role', ['guru', 'siswa'])->name('users.import');
        Route::post('users/import/{role}', [UserImportController::class, 'store'])
            ->whereIn('role', ['guru', 'siswa'])->name('users.import.store');

        Route::patch('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('subjects', SubjectController::class)->except('show');
        Route::resource('academic-years', AcademicYearController::class)->except('show');

        Route::get('classes/{classroom}/students', [ClassStudentController::class, 'index'])->name('classes.students.index');
        Route::post('classes/{classroom}/students', [ClassStudentController::class, 'store'])->name('classes.students.store');
        Route::delete('classes/{classroom}/students/{student}', [ClassStudentController::class, 'destroy'])->name('classes.students.destroy');
        Route::resource('classes', ClassroomController::class)
            ->parameters(['classes' => 'classroom'])
            ->except('show');

        Route::resource('teaching-assignments', TeachingAssignmentController::class)->except('show');
    });
'@

# ---------------------------------------------------------------------------
# Panel kelengkapan (dipakai dashboard, kenaikan kelas, semester)
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/admin/partials/completeness.blade.php' @'
{{-- Butuh variabel: $groups, $summary, $last. Opsional: $remind (bawaan true). --}}
@php
    $incomplete = $groups->where('complete', false);
    $remind = $remind ?? true;
@endphp

<div class="card">
    <div class="card-head">
        <div>
            <h3 class="card-title">Kelengkapan Nilai</h3>
            <p class="hint">Bobot, UTS dan UAS, tugas dan essay yang belum dinilai, serta quiz kedaluwarsa. Hanya siswa aktif yang dihitung.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge {{ $summary['ok'] ? 'badge-success' : 'badge-warning' }}">{{ $summary['complete'] }} dari {{ $summary['total'] }} lengkap</span>
            @if ($remind && $incomplete->isNotEmpty())
                <form method="POST" action="{{ route('admin.reminders.all') }}"
                      data-confirm="Kirim pengingat ke {{ $incomplete->count() }} guru yang nilainya belum lengkap?">
                    @csrf
                    <button type="submit" class="btn btn-soft btn-sm">Ingatkan semua guru</button>
                </form>
            @endif
        </div>
    </div>

    <div class="mb-4 h-2 overflow-hidden rounded-full bg-[#eef0f6]">
        <div class="h-2 rounded-full bg-[#08704f]" style="width: {{ $summary['percent'] }}%"></div>
    </div>

    @if ($incomplete->isEmpty())
        <p class="empty">Semua penugasan sudah lengkap.</p>
    @else
        <div class="space-y-3">
            @foreach ($incomplete as $group)
                @php
                    $lastAt = $last->get($group['teacher_id']);
                    $locked = \App\Support\GradeCompleteness::remindedRecently($lastAt);
                @endphp
                <div class="rounded-xl border border-line p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="font-bold">{{ $group['teacher_name'] }}</div>
                            <div class="text-[13px] text-muted">
                                {{ $group['incomplete'] }} dari {{ $group['total'] }} mapel belum lengkap
                                @if ($lastAt)
                                    &middot; Terakhir diingatkan {{ $lastAt->locale('id')->diffForHumans() }}
                                @endif
                            </div>
                        </div>
                        @if ($remind)
                            @if ($locked)
                                <button type="button" class="btn btn-ghost btn-sm cursor-not-allowed" disabled style="opacity:.5">Sudah diingatkan</button>
                            @else
                                <form method="POST" action="{{ route('admin.reminders.teacher', $group['teacher_id']) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-soft btn-sm">Ingatkan</button>
                                </form>
                            @endif
                        @endif
                    </div>

                    <ul class="mt-3 space-y-3 text-sm">
                        @foreach ($group['items'] as $item)
                            @continue($item['complete'])
                            <li>
                                <span class="font-semibold">{{ $item['subject_name'] }} &middot; {{ $item['class_name'] }}</span>
                                <span class="badge badge-warning ml-1">{{ $item['percent'] }}%</span>
                                <a href="{{ route('admin.teaching-assignments.index', ['class_id' => $item['class_id']]) }}" class="ml-1 text-[12.5px] font-semibold text-brand">Lihat penugasan</a>
                                <ul class="mt-1 list-disc pl-5 text-muted">
                                    @foreach ($item['issues'] as $issue)
                                        <li>{{ $issue['label'] }}</li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif
</div>
'@

# ---------------------------------------------------------------------------
# Kenaikan kelas: gerbang kelengkapan
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/PromotionController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Akhir tahun ajaran: siswa naik tingkat, kelas XII lulus, tahun ajaran baru dibuka. */
class PromotionController extends Controller
{
    private const ROMAN = [10 => 'X', 11 => 'XI', 12 => 'XII'];

    public function show()
    {
        $year = Period::active();
        $classes = $year
            ? $year->classrooms()->with(['students' => fn ($q) => $q->orderBy('name')])->orderBy('grade_level')->orderBy('name')->get()
            : collect();

        $suggest = $classes->mapWithKeys(fn ($c) => [$c->id => $c->grade_level < 12
            ? preg_replace('/^' . self::ROMAN[$c->grade_level] . '\b/', self::ROMAN[$c->grade_level + 1], $c->name)
            : null]);

        $nextName = $year && preg_match('~^(\d{4})/(\d{4})$~', $year->name, $m) ? ($m[1] + 1) . '/' . ($m[2] + 1) : '';

        // Kelengkapan nilai hanya relevan saat semester genap berjalan.
        $panel = $year && $year->active_semester === 2 ? GradeCompleteness::panel() : null;

        return view('admin.promotion.show', compact('year', 'classes', 'suggest', 'nextName') + [
            'groups' => $panel['groups'] ?? collect(),
            'summary' => $panel['summary'] ?? ['total' => 0, 'complete' => 0, 'incomplete' => 0, 'ok' => true, 'percent' => 100],
            'last' => $panel['last'] ?? collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $year = Period::active();

        if (! $year || $year->active_semester !== 2) {
            return back()->with('error', 'Kenaikan kelas hanya bisa dijalankan saat semester genap.');
        }

        // Gerbang kelengkapan nilai: diperiksa ulang di server, bukan hanya di tampilan.
        $panel = GradeCompleteness::panel();

        if (! $panel['summary']['ok']) {
            return back()->with('error', GradeCompleteness::blockMessage($panel['groups']));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:academic_years,name'],
            'start_date' => ['required', 'date', 'after:' . $year->start_date->toDateString()],
            'end_date' => ['required', 'date', 'after:start_date'],
            'target' => ['array'],
            'target.*' => ['required', 'string', 'max:50'],
            'repeat' => ['array'],
            'repeat.*' => ['integer'],
            'confirm' => ['accepted'],
        ], [
            'name.unique' => 'Tahun ajaran ini sudah ada.',
            'start_date.after' => 'Tanggal mulai harus setelah tahun ajaran yang sekarang.',
            'end_date.after' => 'Tanggal selesai harus setelah tanggal mulai.',
            'target.*.required' => 'Nama kelas tujuan wajib diisi.',
            'confirm.accepted' => 'Centang konfirmasi dulu.',
        ]);

        $repeat = array_map('intval', $data['repeat'] ?? []);

        $result = DB::transaction(function () use ($year, $data, $repeat) {
            $classes = $year->classrooms()->with('students')->get();

            $year->update(['is_active' => false]);
            $next = AcademicYear::create([
                'name' => $data['name'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'is_active' => true,
                'active_semester' => 1,
            ]);

            $make = fn (string $name, int $grade) => Classroom::firstOrCreate(
                ['academic_year_id' => $next->id, 'name' => $name],
                ['grade_level' => $grade]
            );

            // Struktur kelas yang sama disiapkan lagi, termasuk kelas X untuk siswa baru.
            foreach ($classes as $class) {
                $make($class->name, (int) $class->grade_level);
            }

            $count = ['up' => 0, 'stay' => 0, 'graduate' => 0];

            foreach ($classes as $class) {
                foreach ($class->students->where('is_active', true) as $student) {
                    if (in_array($student->id, $repeat, true)) {
                        $make($class->name, (int) $class->grade_level)->students()->attach($student->id);
                        $count['stay']++;
                    } elseif ($class->grade_level < 12) {
                        $make($data['target'][$class->id] ?? $class->name . ' (naik)', $class->grade_level + 1)
                            ->students()->attach($student->id);
                        $count['up']++;
                    } else {
                        $count['graduate']++;
                    }
                }
            }

            return $count;
        });

        return redirect()->route('admin.dashboard')->with(
            'success',
            "Tahun ajaran {$data['name']} dibuka: {$result['up']} siswa naik, {$result['stay']} mengulang, {$result['graduate']} lulus. Lanjutkan dengan menugaskan guru."
        );
    }
}
'@

Write-ProjectFile 'resources/views/admin/promotion/show.blade.php' @'
@extends('layouts.app')

@section('title', 'Kenaikan Kelas')
@section('subtitle', 'Dijalankan sekali di akhir semester genap.')

@section('content')
    @if (! $year)
        <div class="card"><p class="empty">Belum ada tahun ajaran aktif.</p></div>
    @elseif ($year->active_semester !== 2)
        <div class="card">
            <p class="empty">Tahun ajaran {{ $year->name }} masih semester ganjil. Tutup semester ganjil dulu di menu Semester.</p>
        </div>
    @else
        <div class="mb-5">
            @include('admin.partials.completeness')
        </div>

        @if (! $summary['ok'])
            <div class="card">
                <div class="notice notice-warning">
                    Nilai belum lengkap di {{ $summary['incomplete'] }} penugasan. Kenaikan kelas baru bisa dijalankan setelah semua guru menyelesaikan nilainya. Gunakan tombol Ingatkan di atas.
                </div>
                <button type="button" class="btn btn-primary cursor-not-allowed" disabled style="opacity:.5">Jalankan Kenaikan Kelas</button>
            </div>
        @else
            <form method="POST" action="{{ route('admin.promotion.store') }}" class="space-y-5"
                  data-confirm="Jalankan kenaikan kelas dan buka tahun ajaran baru? Tindakan ini tidak bisa dibatalkan.">
                @csrf
                <div class="card">
                    <h2 class="card-title mb-4">1. Tahun ajaran baru</h2>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <label class="label">Nama<input name="name" value="{{ old('name', $nextName) }}" class="input mt-1.5" required></label>
                        <label class="label">Mulai<input type="date" name="start_date" value="{{ old('start_date', $year->start_date->copy()->addYear()->format('Y-m-d')) }}" class="input mt-1.5" required></label>
                        <label class="label">Selesai<input type="date" name="end_date" value="{{ old('end_date', $year->end_date->copy()->addYear()->format('Y-m-d')) }}" class="input mt-1.5" required></label>
                    </div>
                </div>

                <div class="card">
                    <h2 class="card-title mb-1">2. Kelas tujuan</h2>
                    <p class="mb-4 text-sm text-muted">Ubah nama kelas tujuan bila ada penjurusan, misalnya XI-IPA-1. Centang hanya siswa yang <b>tinggal kelas</b>.</p>
                    <div class="grid gap-4 lg:grid-cols-2">
                        @foreach ($classes as $class)
                            <div class="rounded-xl border border-line p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold">{{ $class->name }}</span>
                                    <span class="text-muted">&rarr;</span>
                                    @if ($class->grade_level < 12)
                                        <input name="target[{{ $class->id }}]" value="{{ old('target.'.$class->id, $suggest[$class->id]) }}" class="input !w-40 !py-1.5" required>
                                    @else
                                        <span class="badge badge-success">Lulus</span>
                                    @endif
                                </div>
                                <div class="mt-3 max-h-48 space-y-1 overflow-y-auto">
                                    @forelse ($class->students as $student)
                                        <label class="flex items-center gap-2 text-sm">
                                            <input type="checkbox" name="repeat[]" value="{{ $student->id }}" class="accent-brand" @checked(in_array($student->id, old('repeat', [])))>
                                            {{ $student->name }}
                                        </label>
                                    @empty
                                        <p class="text-sm text-muted">Tidak ada siswa.</p>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="card">
                    <h2 class="card-title mb-3">3. Konfirmasi</h2>
                    <label class="mb-4 flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" name="confirm" value="1" class="h-4 w-4 accent-brand">
                        Semua nilai sudah final dan saya ingin menutup tahun ajaran {{ $year->name }}.
                    </label>
                    <button type="submit" class="btn btn-primary">Jalankan Kenaikan Kelas</button>
                </div>
            </form>
        @endif
    @endif
@endsection
'@

# ---------------------------------------------------------------------------
# Semester: peringatan kelengkapan (tidak memblokir)
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/SemesterController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\GradingWeight;
use App\Models\TeachingAssignment;
use App\Support\GradeCompleteness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SemesterController extends Controller
{
    public function show()
    {
        $year = AcademicYear::where('is_active', true)->first();

        if (! $year) {
            return view('admin.semester.show', ['year' => null, 'stats' => []]);
        }

        $assignmentIds = TeachingAssignment::query()
            ->whereHas('classroom', fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('semester', $year->active_semester)
            ->pluck('id');

        // Peringatan kelengkapan nilai semester ganjil (tidak memblokir penutupan).
        $panel = $year->active_semester === 1 ? GradeCompleteness::panel() : null;

        return view('admin.semester.show', [
            'year' => $year,
            'stats' => [
                'classes' => $year->classrooms()->count(),
                'assignments' => $assignmentIds->count(),
                'quizzes' => DB::table('quizzes')->whereIn('teaching_assignment_id', $assignmentIds)->count(),
                'tasks' => DB::table('assignments')->whereIn('teaching_assignment_id', $assignmentIds)->count(),
                'ungraded' => DB::table('submissions as s')
                    ->join('assignments as a', 'a.id', '=', 's.assignment_id')
                    ->whereIn('a.teaching_assignment_id', $assignmentIds)
                    ->whereNull('s.graded_at')
                    ->count(),
            ],
        ] + ($panel ? [
            'groups' => $panel['groups'],
            'summary' => $panel['summary'],
            'last' => $panel['last'],
        ] : []));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->validate(
            ['confirm' => ['accepted']],
            ['confirm.accepted' => 'Centang konfirmasi dulu sebelum menutup semester.']
        );

        $result = DB::transaction(function () {
            $year = AcademicYear::where('is_active', true)->lockForUpdate()->first();

            if (! $year) {
                return ['error', 'Belum ada tahun ajaran aktif.'];
            }

            if ($year->active_semester >= 2) {
                return ['error', 'Semester genap sudah berjalan. Akhiri tahun ajaran lewat menu Kenaikan Kelas.'];
            }

            $sources = TeachingAssignment::query()
                ->whereHas('classroom', fn ($q) => $q->where('academic_year_id', $year->id))
                ->where('semester', 1)
                ->with('gradingWeight')
                ->get();

            $copied = 0;

            foreach ($sources as $source) {
                $new = TeachingAssignment::firstOrCreate(
                    ['class_id' => $source->class_id, 'subject_id' => $source->subject_id, 'semester' => 2],
                    ['teacher_id' => $source->teacher_id]
                );

                if (! $new->wasRecentlyCreated) {
                    continue;
                }

                $copied++;

                if ($source->gradingWeight) {
                    GradingWeight::updateOrCreate(
                        ['teaching_assignment_id' => $new->id],
                        [
                            'assignment_weight' => $source->gradingWeight->assignment_weight,
                            'quiz_weight' => $source->gradingWeight->quiz_weight,
                            'uts_weight' => $source->gradingWeight->uts_weight,
                            'uas_weight' => $source->gradingWeight->uas_weight,
                            'count_missing_as_zero' => $source->gradingWeight->count_missing_as_zero,
                        ]
                    );
                }
            }

            $year->update(['active_semester' => 2]);

            return ['success', "Semester ganjil ditutup. Semester genap dimulai dengan {$copied} penugasan. Nilai semester ganjil tetap tersimpan."];
        });

        return redirect()->route('admin.semester.show')->with($result[0], $result[1]);
    }
}
'@

Write-ProjectFile 'resources/views/admin/semester/show.blade.php' @'
@extends('layouts.app')

@section('title', 'Semester')
@section('subtitle', 'Tutup semester untuk memulai semester berikutnya tanpa menghapus nilai.')

@section('content')
    @if (! $year)
        <x-ui.card>
            <x-ui.empty>Belum ada tahun ajaran aktif. Aktifkan satu tahun ajaran dulu di menu Tahun Ajaran.</x-ui.empty>
        </x-ui.card>
    @else
        <x-ui.card class="mb-4">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <h2 class="text-lg font-bold">Tahun ajaran {{ $year->name }}</h2>
                <x-ui.badge variant="primary">Semester {{ $year->active_semester === 2 ? 'Genap' : 'Ganjil' }} berjalan</x-ui.badge>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                @foreach ([
                    'classes' => 'Kelas',
                    'assignments' => 'Penugasan guru',
                    'quizzes' => 'Quiz',
                    'tasks' => 'Tugas',
                    'ungraded' => 'Tugas belum dinilai',
                ] as $key => $label)
                    <div class="rounded-[14px] bg-[#f4f6fb] p-4">
                        <div class="text-2xl font-bold text-brand">{{ $stats[$key] ?? 0 }}</div>
                        <div class="text-[13px] font-bold text-muted">{{ $label }}</div>
                    </div>
                @endforeach
            </div>
        </x-ui.card>

        @if ($year->active_semester === 1 && isset($summary))
            <div class="mb-4">
                @include('admin.partials.completeness')
            </div>
        @endif

        @if ($year->active_semester === 1)
            <x-ui.card>
                <h2 class="mb-2 text-lg font-bold">Tutup Semester Ganjil</h2>

                @if (isset($summary) && ! $summary['ok'])
                    <p class="mb-3 rounded-[12px] bg-[#fff1d6] px-3 py-2.5 text-[13px] font-bold text-[#8a5a00]">
                        Nilai belum lengkap di {{ $summary['incomplete'] }} penugasan (lihat panel di atas). Ini hanya peringatan, semester tetap bisa ditutup.
                    </p>
                @endif

                @if (($stats['ungraded'] ?? 0) > 0)
                    <p class="mb-3 rounded-[12px] bg-[#fff1d6] px-3 py-2.5 text-[13px] font-bold text-[#8a5a00]">
                        Masih ada {{ $stats['ungraded'] }} pengumpulan tugas yang belum dinilai. Sebaiknya guru menyelesaikannya dulu.
                    </p>
                @endif

                <ul class="mb-4 list-disc space-y-1 pl-5 text-sm text-muted">
                    <li>Semester genap dimulai, semua penugasan guru disalin beserta bobot nilainya.</li>
                    <li>Materi, tugas, dan quiz di semester genap mulai kosong.</li>
                    <li>Nilai, quiz, dan tugas semester ganjil <strong>tidak dihapus</strong>.</li>
                    <li>Tindakan ini tidak bisa dibatalkan dari aplikasi.</li>
                </ul>

                <form method="POST" action="{{ route('admin.semester.close') }}" class="space-y-4" data-confirm="Tutup semester ganjil sekarang?">
                    @csrf
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="confirm" value="1">
                        <span class="text-sm font-bold">Saya paham dan ingin menutup semester ganjil</span>
                    </label>
                    <div>
                        <x-ui.button variant="primary" type="submit">Tutup Semester Ganjil</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @else
            <x-ui.card>
                <h2 class="mb-2 text-lg font-bold">Semester Genap sedang berjalan</h2>
                <p class="mb-4 text-sm text-muted">Setelah UAS selesai dan semua nilai lengkap, akhiri tahun ajaran: siswa naik tingkat, kelas XII lulus, dan tahun ajaran baru dibuka.</p>
                <a href="{{ route('admin.promotion.show') }}" class="btn btn-primary">Buka Kenaikan Kelas</a>
            </x-ui.card>
        @endif
    @endif
@endsection
'@

# ---------------------------------------------------------------------------
# Dashboard admin dan guru
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/DashboardController.php' @'
<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Notice;
use App\Models\Quiz;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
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

        return view('dashboards.siswa', compact('classroom', 'assignments', 'tasks', 'quizzes', 'subjectNames'));
    }
}
'@

Write-ProjectFile 'resources/views/dashboards/admin.blade.php' @'
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('dashboards._hero', ['text' => $year
        ? 'Tahun ajaran '.$year->name.', semester '.\App\Support\Period::label($year->active_semester).'.'
        : 'Belum ada tahun ajaran aktif.'])

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Siswa aktif', $students, route('admin.users.index', ['role' => 'siswa'])],
            ['Guru aktif', $teachers, route('admin.users.index', ['role' => 'guru'])],
            ['Kelas tahun ini', $classes->count(), route('admin.classes.index')],
            ['Mata pelajaran', $subjects, route('admin.subjects.index')],
        ] as [$label, $value, $url])
            <a href="{{ $url }}" class="stat transition hover:border-brand">
                <div class="stat-label">{{ $label }}</div>
                <div class="stat-value">{{ $value }}</div>
            </a>
        @endforeach
    </div>

    @if ($year && $summary['total'] > 0)
        <div class="mt-5">
            @include('admin.partials.completeness')
        </div>
    @endif

    @php $done = collect($steps)->where(1, true)->count(); @endphp

    <div class="mt-5 grid gap-5 lg:grid-cols-5">
        <div class="card self-start lg:col-span-2">
            <div class="card-head">
                <h3 class="card-title">Persiapan tahun ajaran</h3>
                <span class="badge {{ $done === count($steps) ? 'badge-success' : 'badge-primary' }}">{{ $done }} / {{ count($steps) }}</span>
            </div>
            <ol class="space-y-1">
                @foreach ($steps as $i => [$label, $ok, $url])
                    <li>
                        <a href="{{ $url }}" class="flex items-center gap-3 rounded-lg px-2 py-2 text-sm hover:bg-canvas">
                            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full text-xs font-bold {{ $ok ? 'bg-[#e3f8ef] text-[#08704f]' : 'bg-brand-soft text-brand' }}">
                                @if ($ok)
                                    &check;
                                @else
                                    {{ $i + 1 }}
                                @endif
                            </span>
                            <span class="{{ $ok ? 'text-muted line-through' : 'font-semibold' }}">{{ $label }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>

        <div class="card lg:col-span-3">
            <div class="card-head">
                <h3 class="card-title">Kondisi kelas</h3>
                @if ($unplaced > 0)
                    <span class="badge badge-warning">{{ $unplaced }} siswa belum punya kelas</span>
                @endif
            </div>
            @if ($classes->isEmpty())
                <p class="empty">Belum ada kelas di tahun ajaran aktif.</p>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Kelas</th><th>Siswa</th><th>Guru ditugaskan</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($classes as $class)
                                <tr>
                                    <td class="font-semibold">{{ $class->name }}</td>
                                    <td>{!! $class->members_count ? e($class->members_count) : '<span class="badge badge-warning">Kosong</span>' !!}</td>
                                    <td>{!! $class->teaching_assignments_count ? e($class->teaching_assignments_count) : '<span class="badge badge-warning">Belum ada</span>' !!}</td>
                                    <td class="text-right whitespace-nowrap">
                                        <a href="{{ route('admin.classes.students.index', $class) }}" class="btn btn-ghost btn-sm">Siswa</a>
                                        <a href="{{ route('admin.teaching-assignments.index', ['class_id' => $class->id]) }}" class="btn btn-ghost btn-sm">Guru</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/dashboards/guru.blade.php' @'
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('dashboards._hero', ['text' => $year
        ? 'Tahun ajaran '.$year->name.', semester '.\App\Support\Period::label($year->active_semester).'.'
        : 'Belum ada tahun ajaran aktif.'])

    @foreach ($reminders as $reminder)
        <div class="notice notice-warning" role="alert">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="font-bold">{{ $reminder->title }}</div>
                    @if ($reminder->body)
                        <p class="mt-1 whitespace-pre-line font-normal">{{ $reminder->body }}</p>
                    @endif
                    <p class="mt-1 text-[12.5px] font-normal">
                        Dari {{ $reminder->sender?->name ?? 'Sistem' }} &middot; {{ $reminder->created_at->format('d M Y H:i') }}
                        &middot; Rincian dan tautan ada di checklist di bawah.
                    </p>
                </div>
                <form method="POST" action="{{ route('notices.read', $reminder) }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm">Tandai dibaca</button>
                </form>
            </div>
        </div>
    @endforeach

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Mapel diajar', $assignments->count()],
            ['Total siswa', $studentCount],
            ['Tugas perlu dinilai', $toGrade->count()],
            ['Essay perlu dinilai', $essays->count()],
        ] as [$label, $value])
            <div class="stat"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div></div>
        @endforeach
    </div>

    @if ($checklist->isNotEmpty())
        @php $belum = $checklist->where('complete', false)->count(); @endphp
        <div class="card mt-5">
            <div class="card-head">
                <h3 class="card-title">Kelengkapan nilai kelasmu</h3>
                <span class="badge {{ $belum === 0 ? 'badge-success' : 'badge-warning' }}">{{ $checklist->count() - $belum }} dari {{ $checklist->count() }} lengkap</span>
            </div>
            @if ($belum === 0)
                <p class="empty">Semua nilai sudah lengkap. Terima kasih.</p>
            @else
                <div class="space-y-3">
                    @foreach ($checklist as $item)
                        <div class="rounded-xl border border-line p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="font-semibold">{{ $item['subject_name'] }} &middot; {{ $item['class_name'] }}</div>
                                @if ($item['complete'])
                                    <span class="badge badge-success">Lengkap</span>
                                @else
                                    <span class="badge badge-warning">{{ $item['percent'] }}%</span>
                                @endif
                            </div>
                            @unless ($item['complete'])
                                <ul class="mt-2 space-y-1 text-sm">
                                    @foreach ($item['issues'] as $issue)
                                        <li><a href="{{ $issue['url'] }}" class="font-semibold text-brand hover:underline">{{ $issue['label'] }}</a></li>
                                    @endforeach
                                </ul>
                            @endunless
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <div class="mt-5 grid gap-5 lg:grid-cols-5">
        <div class="card self-start lg:col-span-3">
            <div class="card-head"><h3 class="card-title">Kelas yang kamu ajar</h3></div>
            @forelse ($assignments as $ta)
                <div class="list-row">
                    <div>
                        <a href="{{ route('guru.classes.show', $ta->class_id) }}" class="font-semibold hover:text-brand">{{ $ta->subject->name }} &middot; {{ $ta->classroom->name }}</a>
                        <div class="text-[13px] text-muted">{{ $ta->classroom->students_count }} siswa</div>
                    </div>
                    <a href="{{ route('guru.classes.show', $ta->class_id) }}" class="btn btn-soft btn-sm">Buka kelas</a>
                </div>
            @empty
                <p class="empty">Kamu belum punya penugasan di semester ini. Hubungi admin.</p>
            @endforelse
        </div>

        <div class="card self-start lg:col-span-2">
            <div class="card-head"><h3 class="card-title">Perlu kamu kerjakan</h3></div>
            @foreach ($toGrade->take(5) as $submission)
                <a href="{{ route('teacher.assignments.show', $submission->assignment_id) }}" class="list-row">
                    <span class="text-sm"><b>{{ $submission->student->name }}</b><br><span class="text-muted">{{ $submission->assignment->title }}</span></span>
                    <span class="badge badge-warning">Nilai tugas</span>
                </a>
            @endforeach
            @foreach ($essays->take(5) as $essay)
                <a href="{{ route('teacher.quizzes.review', [$essay->quiz_id, $essay->id]) }}" class="list-row">
                    <span class="text-sm"><b>{{ $essay->name }}</b><br><span class="text-muted">{{ $essay->title }}</span></span>
                    <span class="badge badge-warning">Nilai essay</span>
                </a>
            @endforeach
            @foreach ($drafts as $draft)
                <a href="{{ route('teacher.quizzes.edit', $draft) }}" class="list-row">
                    <span class="text-sm font-semibold">{{ $draft->title }}</span>
                    <span class="badge badge-muted">Quiz draf</span>
                </a>
            @endforeach
            @if ($toGrade->isEmpty() && $essays->isEmpty() && $drafts->isEmpty())
                <p class="empty">Semua sudah beres.</p>
            @endif
        </div>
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

- **Admin**: pengguna (import guru dan siswa dari daftar "Nama, email"), mapel, tahun ajaran, kelas, penempatan siswa, penugasan guru, tutup semester, kenaikan kelas, pemantauan kelengkapan nilai, pemberitahuan.
- **Guru**: materi (berkas atau YouTube), tugas, quiz (pilihan ganda dan essay), bobot nilai, rekap nilai dengan UTS/UAS, checklist kelengkapan nilai, pemberitahuan.
- **Siswa**: materi, tugas, quiz (sekali kerja, ada timer), nilai per periode, pemberitahuan.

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

## Catatan penting

- **Berkas privat**: materi, lampiran tugas, dan jawaban siswa disimpan di `storage/app/private` dan hanya bisa diunduh setelah login dengan hak akses yang sesuai. Bila memiliki materi lama dari versi sebelumnya, jalankan sekali: `php artisan materials:move-to-private` (tambahkan `--dry-run` untuk simulasi).
- **Bobot nilai**: total empat komponen (Tugas, Quiz, UTS, UAS) harus 100%. Opsi "hitung 0" membuat tugas yang lewat batas tanpa pengumpulan dan quiz yang tertutup tanpa dikerjakan dihitung 0. Nilai akhir bertanda "Belum lengkap" bila ada komponen berbobot yang kosong.
- **Periode arsip**: data semester atau tahun ajaran lama hanya bisa dilihat. Quiz, bobot, dan konten periode arsip tidak bisa diubah.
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

Write-ProjectFile 'tests/Feature/GradeCompletenessTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\ExamScore;
use App\Models\GradingWeight;
use App\Models\Notice;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\GradeCompleteness;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GradeCompletenessTest extends TestCase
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

    private function taSatu(): TeachingAssignment
    {
        return TeachingAssignment::orderBy('id')->firstOrFail();
    }

    private function laporan(TeachingAssignment $ta): array
    {
        return GradeCompleteness::forActive()->firstWhere('ta_id', (int) $ta->id);
    }

    private function jumlah(array $report, string $key): ?int
    {
        return collect($report['issues'])->pluck('count', 'key')->get($key);
    }

    /** Membuat semua penugasan lengkap: bobot 100, UTS dan UAS semua siswa, tugas ternilai. */
    private function lengkapiSemuaNilai(): void
    {
        foreach (TeachingAssignment::all() as $ta) {
            GradingWeight::updateOrCreate(
                ['teaching_assignment_id' => $ta->id],
                ['assignment_weight' => 25, 'quiz_weight' => 25, 'uts_weight' => 25, 'uas_weight' => 25]
            );

            foreach (ClassMember::where('class_id', $ta->class_id)->pluck('student_id') as $studentId) {
                ExamScore::updateOrCreate(
                    ['teaching_assignment_id' => $ta->id, 'student_id' => $studentId],
                    ['uts' => 80, 'uas' => 85]
                );
            }
        }

        Submission::whereNull('graded_at')->update(['score' => 80, 'graded_at' => now()]);
    }

    private function masukSemesterGenap(): void
    {
        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);
        TeachingAssignment::query()->update(['semester' => 2]);
    }

    public function test_laporan_mendeteksi_bobot_dan_nilai_ujian_yang_kurang(): void
    {
        $ta = $this->taSatu();
        $report = $this->laporan($ta);

        $this->assertFalse($report['complete']);
        $this->assertSame(5, $this->jumlah($report, 'exams'));
        $this->assertNull($this->jumlah($report, 'weights'));

        // Penugasan kedua belum punya bobot sama sekali.
        $kedua = TeachingAssignment::orderBy('id')->skip(1)->firstOrFail();
        $this->assertNotNull($this->jumlah($this->laporan($kedua), 'weights'));
    }

    public function test_siswa_nonaktif_tidak_dihitung(): void
    {
        User::where('email', 'budi@sekolah.test')->update(['is_active' => false]);

        $this->assertSame(4, $this->jumlah($this->laporan($this->taSatu()), 'exams'));
    }

    public function test_essay_belum_dinilai_dan_attempt_kedaluwarsa_terdeteksi(): void
    {
        $quiz = Quiz::firstOrFail();

        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(20),
            'score' => null,
        ]);
        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $this->user('budi@sekolah.test')->id,
            'started_at' => now()->subHours(3),
        ]);

        $report = $this->laporan($this->taSatu());

        $this->assertSame(1, $this->jumlah($report, 'essays'));
        $this->assertSame(1, $this->jumlah($report, 'expired'));
    }

    public function test_semua_lengkap_setelah_dilengkapi(): void
    {
        $this->lengkapiSemuaNilai();

        $summary = GradeCompleteness::summary(GradeCompleteness::forActive());

        $this->assertTrue($summary['ok']);
        $this->assertSame(100, $summary['percent']);
    }

    public function test_kenaikan_kelas_ditolak_lalu_berhasil_setelah_lengkap(): void
    {
        $this->masukSemesterGenap();
        $admin = $this->user('admin@sekolah.test');

        $payload = [
            'name' => '2027/2028',
            'start_date' => '2027-07-12',
            'end_date' => '2028-06-24',
            'confirm' => 1,
            'target' => [
                Classroom::where('name', 'X-1')->value('id') => 'XI-1',
                Classroom::where('name', 'XI-1')->value('id') => 'XII-1',
            ],
        ];

        // Halaman menyembunyikan form selama belum lengkap.
        $this->actingAs($admin)->get(route('admin.promotion.show'))
            ->assertOk()->assertSee('belum lengkap')->assertDontSee('name="confirm"', false);

        $this->actingAs($admin)->post(route('admin.promotion.store'), $payload)
            ->assertSessionHas('error');

        $this->assertSame(1, AcademicYear::count());
        $this->assertStringContainsString('Guru Contoh', session('error'));

        $this->lengkapiSemuaNilai();

        $this->actingAs($admin)->get(route('admin.promotion.show'))
            ->assertOk()->assertSee('name="confirm"', false);

        $this->actingAs($admin)->post(route('admin.promotion.store'), $payload)
            ->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseHas('academic_years', ['name' => '2027/2028', 'is_active' => true]);
    }

    public function test_penutupan_semester_hanya_peringatan_tidak_memblokir(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($admin)->get(route('admin.semester.show'))
            ->assertOk()->assertSee('Kelengkapan Nilai')->assertSee('hanya peringatan');

        $this->actingAs($admin)->post(route('admin.semester.close'), ['confirm' => 1])
            ->assertSessionHas('success');

        $this->assertSame(2, (int) AcademicYear::where('is_active', true)->value('active_semester'));
    }

    public function test_admin_mengingatkan_guru_dan_tidak_dobel_dalam_12_jam(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Kelengkapan Nilai')->assertSee('Ingatkan semua guru');

        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('success');

        $notice = Notice::where('recipient_id', $guru->id)->where('type', 'grade_reminder')->firstOrFail();
        $this->assertSame($admin->id, (int) $notice->sender_id);
        $this->assertStringContainsString('UTS', $notice->body);
        $this->assertSame('/guru', $notice->safe_link);

        // Kedua kali dalam 12 jam: ditolak.
        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.reminders.all'))
            ->assertSessionHas('error');
        $this->assertSame(1, Notice::where('type', 'grade_reminder')->count());

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Terakhir diingatkan')->assertSee('Sudah diingatkan');

        // Setelah 13 jam boleh lagi.
        $this->travel(13)->hours();
        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('success');
        $this->assertSame(2, Notice::where('type', 'grade_reminder')->count());
    }

    public function test_ingatkan_semua_guru_dan_guru_lengkap_tidak_diingatkan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($admin)->post(route('admin.reminders.all'))->assertSessionHas('success');
        $this->assertSame(1, Notice::where('recipient_id', $guru->id)->where('type', 'grade_reminder')->count());

        $this->lengkapiSemuaNilai();
        $this->travel(13)->hours();

        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru))
            ->assertSessionHas('error');
        $this->assertSame(1, Notice::where('type', 'grade_reminder')->count());
    }

    public function test_hanya_admin_yang_bisa_mengingatkan(): void
    {
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($guru)->post(route('admin.reminders.teacher', $guru))->assertForbidden();
        $this->actingAs($guru)->post(route('admin.reminders.all'))->assertForbidden();
    }

    public function test_dashboard_guru_menampilkan_banner_dan_checklist(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()->assertSee('Kelengkapan nilai kelasmu')->assertDontSee('Lengkapi nilai sebelum akhir semester');

        $this->actingAs($admin)->post(route('admin.reminders.teacher', $guru));

        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()
            ->assertSee('Lengkapi nilai sebelum akhir semester')
            ->assertSee('belum punya nilai UTS atau UAS');

        $notice = Notice::where('type', 'grade_reminder')->firstOrFail();
        $this->actingAs($guru)->post(route('notices.read', $notice))->assertRedirect();

        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()->assertDontSee('Lengkapi nilai sebelum akhir semester');
    }
}
'@

# ---------------------------------------------------------------------------
# Perintah penutup (tidak ada migration baru di fase ini)
# ---------------------------------------------------------------------------

Write-Host '=== Menjalankan perintah proyek ===' -ForegroundColor Green

Invoke-Step 'composer dump-autoload' { composer dump-autoload }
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
Write-Host '=== FASE 2b SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'CATATAN:' -ForegroundColor Yellow
Write-Host '  - Fase ini tidak punya migration baru (tabel notices sudah dibuat di FASE 2a), jadi tidak ada konfirmasi backup database.'
Write-Host '  - .env tidak disentuh.'
Write-Host '  - Kenaikan Kelas sekarang terkunci sampai semua penugasan semester genap lengkap.'
Write-Host '  - FASE 3 akan memakai sistem pemberitahuan untuk peringatan siswa.'