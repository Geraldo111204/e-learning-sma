<#
  FASE 5b - P2.3 KKM per mapel + predikat, P2.4 ekspor CSV dan cetak rekap nilai, P2.7 lupa password lewat admin
  Bergantung pada FASE 1 sampai 5a.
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

if (-not (Test-Path 'app/Models/AuditLog.php') -or -not (Test-Path 'app/Http/Controllers/PasswordController.php')) {
    throw 'Berkas FASE 5a tidak ditemukan (AuditLog / PasswordController). Jalankan FASE 5a dulu.'
}

$root = (Get-Location).Path
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
$backupRoot = Join-Path $root ('_backup_fase5b_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

Write-Host '=== FASE 5b: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# Migration: KKM per mapel
# ---------------------------------------------------------------------------

Write-ProjectFile 'database/migrations/2026_12_10_100000_add_kkm_to_subjects_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            // Kriteria Ketuntasan Minimal (0-100). Mapel yang sudah ada otomatis 75.
            $table->unsignedTinyInteger('kkm')->default(75)->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn('kkm');
        });
    }
};
'@

# ---------------------------------------------------------------------------
# Mapel: model, controller, view
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Models/Subject.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    protected $fillable = ['name', 'code', 'kkm'];

    protected function casts(): array
    {
        return ['kkm' => 'integer'];
    }

    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Admin/SubjectController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Support\GradeCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    public function index()
    {
        $subjects = Subject::withCount('teachingAssignments')->orderBy('name')->get();

        return view('admin.subjects.index', compact('subjects'));
    }

    public function create()
    {
        return view('admin.subjects.form', ['subject' => new Subject(['kkm' => GradeCalculator::DEFAULT_KKM])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Subject::create($this->validated($request));

        return redirect()->route('admin.subjects.index')
            ->with('success', 'Mata pelajaran berhasil ditambahkan.');
    }

    public function edit(Subject $subject)
    {
        return view('admin.subjects.form', compact('subject'));
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        $subject->update($this->validated($request, $subject));

        return redirect()->route('admin.subjects.index')
            ->with('success', 'Mata pelajaran berhasil diperbarui.');
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        if ($subject->teachingAssignments()->exists()) {
            return back()->with('error', 'Mata pelajaran masih dipakai di penugasan guru, jadi tidak bisa dihapus.');
        }

        $subject->delete();

        return redirect()->route('admin.subjects.index')
            ->with('success', 'Mata pelajaran berhasil dihapus.');
    }

    private function validated(Request $request, ?Subject $subject = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:10', Rule::unique('subjects', 'code')->ignore($subject?->id)],
            'kkm' => ['required', 'integer', 'between:0,100'],
        ], [
            'name.required' => 'Nama mata pelajaran wajib diisi.',
            'code.required' => 'Kode wajib diisi.',
            'code.max' => 'Kode maksimal 10 karakter.',
            'code.unique' => 'Kode ini sudah dipakai mata pelajaran lain.',
            'kkm.required' => 'KKM wajib diisi.',
            'kkm.integer' => 'KKM harus berupa bilangan bulat.',
            'kkm.between' => 'KKM harus antara 0 sampai 100.',
        ]);
    }
}
'@

Write-ProjectFile 'resources/views/admin/subjects/form.blade.php' @'
@extends('layouts.app')

@section('title', $subject->exists ? 'Edit Mata Pelajaran' : 'Tambah Mata Pelajaran')

@section('content')
    <div class="card max-w-lg">
        <form method="POST"
              action="{{ $subject->exists ? route('admin.subjects.update', $subject) : route('admin.subjects.store') }}"
              class="space-y-4">
            @csrf
            @if ($subject->exists)
                @method('PUT')
            @endif

            <div>
                <label for="code" class="label">Kode (contoh: MTK)</label>
                <input id="code" name="code" type="text" value="{{ old('code', $subject->code) }}" required maxlength="10"
                       class="input">
                @error('code')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="name" class="label">Nama (contoh: Matematika)</label>
                <input id="name" name="name" type="text" value="{{ old('name', $subject->name) }}" required
                       class="input">
                @error('name')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="kkm" class="label">KKM (0 sampai 100)</label>
                <input id="kkm" name="kkm" type="number" min="0" max="100" value="{{ old('kkm', $subject->kkm ?? \App\Support\GradeCalculator::DEFAULT_KKM) }}" required
                       class="input !w-32">
                <p class="hint">Nilai akhir di bawah KKM ditandai di rekap guru dan nilai siswa. Predikat A sampai D dihitung dari KKM ini.</p>
                @error('kkm')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="btn btn-primary flex-1">Simpan</button>
                <a href="{{ route('admin.subjects.index') }}"
                   class="btn btn-ghost">Batal</a>
            </div>
        </form>
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/admin/subjects/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Mata Pelajaran')
@section('subtitle', 'Kelola daftar mata pelajaran dan KKM-nya.')

@section('content')
    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="badge badge-primary">{{ $subjects->count() }} mata pelajaran</span>
            <a href="{{ route('admin.subjects.create') }}"
               class="btn btn-primary">+ Tambah</a>
        </div>

        @if ($subjects->isEmpty())
            <p class="empty">Belum ada mata pelajaran.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama</th>
                            <th class="text-right">KKM</th>
                            <th>Penugasan</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subjects as $subject)
                            <tr>
                                <td><span class="badge badge-primary">{{ $subject->code }}</span></td>
                                <td class="font-semibold">{{ $subject->name }}</td>
                                <td class="text-right font-semibold">{{ $subject->kkm }}</td>
                                <td class="text-muted">{{ $subject->teaching_assignments_count }} kelas</td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.subjects.edit', $subject) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.subjects.destroy', $subject) }}"
                                              data-confirm="Hapus mata pelajaran {{ $subject->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
'@

# ---------------------------------------------------------------------------
# Perhitungan nilai: predikat dan KKM
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Support/GradeCalculator.php' @'
<?php

namespace App\Support;

use App\Models\GradingWeight;

class GradeCalculator
{
    /** Bobot bawaan (persen) bila guru belum menyimpan bobot. */
    public const DEFAULTS = ['assignment' => 20, 'quiz' => 20, 'uts' => 30, 'uas' => 30];

    public const LABELS = ['assignment' => 'Tugas', 'quiz' => 'Quiz', 'uts' => 'UTS', 'uas' => 'UAS'];

    /** KKM bawaan bila mapel belum diatur. */
    public const DEFAULT_KKM = 75;

    public static function weights(?GradingWeight $saved): array
    {
        return $saved ? [
            'assignment' => (int) $saved->assignment_weight,
            'quiz' => (int) $saved->quiz_weight,
            'uts' => (int) $saved->uts_weight,
            'uas' => (int) $saved->uas_weight,
        ] : self::DEFAULTS;
    }

    /** Apakah tugas/quiz yang tidak dikerjakan dihitung 0 (pilihan guru di halaman Bobot Nilai). */
    public static function countsMissingAsZero(?GradingWeight $saved): bool
    {
        return (bool) ($saved?->count_missing_as_zero);
    }

    /**
     * Nilai akhir dihitung dari komponen yang sudah ada nilainya; bobotnya
     * dinormalkan, jadi komponen yang belum diisi tidak dianggap nol.
     * Gunakan summary() bila perlu tahu apakah nilainya sudah lengkap.
     */
    public static function finalScore(array $scores, array $weights): ?float
    {
        return self::summary($scores, $weights)['final'];
    }

    /**
     * Mengembalikan ['final' => ?float, 'complete' => bool].
     * "complete" berarti semua komponen yang bobotnya lebih dari 0 sudah punya nilai.
     */
    public static function summary(array $scores, array $weights): array
    {
        $sum = 0;
        $total = 0;
        $complete = true;

        foreach ($weights as $key => $weight) {
            if ($weight <= 0) {
                continue;
            }

            if (($scores[$key] ?? null) === null) {
                $complete = false;
                continue;
            }

            $sum += $scores[$key] * $weight;
            $total += $weight;
        }

        return [
            'final' => $total > 0 ? round($sum / $total, 2) : null,
            'complete' => $complete && $total > 0,
        ];
    }

    /**
     * Predikat A-D berdasarkan KKM. Interval = (100 - KKM) / 3.
     * D di bawah KKM, C mulai KKM, B mulai KKM + interval, A mulai KKM + 2 x interval.
     */
    public static function predicate(?float $score, int $kkm): ?string
    {
        if ($score === null) {
            return null;
        }

        $kkm = max(0, min(100, $kkm));
        $step = (100 - $kkm) / 3;

        if ($score < $kkm) {
            return 'D';
        }

        if ($score >= $kkm + 2 * $step) {
            return 'A';
        }

        return $score >= $kkm + $step ? 'B' : 'C';
    }

    /** Kelas badge untuk predikat. */
    public static function predicateBadge(?string $predicate): string
    {
        return match ($predicate) {
            'A' => 'badge-success',
            'B' => 'badge-primary',
            'C' => 'badge-warning',
            'D' => 'badge-danger',
            default => 'badge-muted',
        };
    }

    /** Keterangan batas predikat untuk satu KKM, contoh: "A >= 91.67 | B >= 83.33 | C >= 75 | D < 75". */
    public static function legend(int $kkm): string
    {
        $kkm = max(0, min(100, $kkm));
        $step = (100 - $kkm) / 3;
        $f = fn (float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        return 'A >= ' . $f($kkm + 2 * $step) . ' | B >= ' . $f($kkm + $step) . ' | C >= ' . $f((float) $kkm) . ' | D < ' . $f((float) $kkm);
    }
}
'@

Write-ProjectFile 'app/Support/Gradebook.php' @'
<?php

namespace App\Support;

use App\Models\ExamScore;
use App\Models\GradingWeight;
use Illuminate\Support\Facades\DB;

/** Sumber tunggal perhitungan nilai, dipakai rekap guru, ekspor, cetak, dan halaman nilai siswa. */
class Gradebook
{
    public static function forAssignment(int $id): array
    {
        $saved = GradingWeight::where('teaching_assignment_id', $id)->first();
        $weights = GradeCalculator::weights($saved);
        $zeroMissing = GradeCalculator::countsMissingAsZero($saved);

        $kkm = (int) (DB::table('teaching_assignments as ta')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->where('ta.id', $id)
            ->value('s.kkm') ?? GradeCalculator::DEFAULT_KKM);

        $students = DB::table('class_members as cm')
            ->join('users as u', 'u.id', '=', 'cm.student_id')
            ->join('teaching_assignments as ta', 'ta.class_id', '=', 'cm.class_id')
            ->where('ta.id', $id)
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        $quizzes = DB::table('quiz_attempts as qa')
            ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
            ->where('q.teaching_assignment_id', $id)
            ->where('q.is_published', true)
            ->whereNotNull('qa.score')
            ->orderBy('q.start_at')
            ->get(['qa.student_id', 'q.id as item_id', 'q.title', 'qa.score'])
            ->groupBy('student_id');

        $tasks = DB::table('submissions as s')
            ->join('assignments as a', 'a.id', '=', 's.assignment_id')
            ->where('a.teaching_assignment_id', $id)
            ->where('a.is_published', true)
            ->whereNotNull('s.score')
            ->orderBy('a.deadline_at')
            ->get(['s.student_id', 'a.id as item_id', 'a.title', 's.score'])
            ->groupBy('student_id');

        $exams = ExamScore::where('teaching_assignment_id', $id)->get()->keyBy('student_id');

        // Bahan "hitung 0": tugas yang batasnya lewat dan quiz yang sudah ditutup.
        $closedTasks = collect();
        $closedQuizzes = collect();
        $submitted = collect();
        $attempted = collect();

        if ($zeroMissing) {
            $closedTasks = DB::table('assignments')
                ->where('teaching_assignment_id', $id)
                ->where('is_published', true)
                ->where('deadline_at', '<', now())
                ->orderBy('deadline_at')
                ->get(['id', 'title']);

            $closedQuizzes = DB::table('quizzes')
                ->where('teaching_assignment_id', $id)
                ->where('is_published', true)
                ->where('end_at', '<', now())
                ->orderBy('start_at')
                ->get(['id', 'title']);

            $submitted = DB::table('submissions as s')
                ->join('assignments as a', 'a.id', '=', 's.assignment_id')
                ->where('a.teaching_assignment_id', $id)
                ->get(['s.student_id', 's.assignment_id'])
                ->groupBy('student_id')
                ->map(fn ($rows) => $rows->pluck('assignment_id')->map(fn ($v) => (int) $v)->all());

            $attempted = DB::table('quiz_attempts as qa')
                ->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
                ->where('q.teaching_assignment_id', $id)
                ->get(['qa.student_id', 'qa.quiz_id'])
                ->groupBy('student_id')
                ->map(fn ($rows) => $rows->pluck('quiz_id')->map(fn ($v) => (int) $v)->all());
        }

        $rows = $students->map(function ($student) use ($quizzes, $tasks, $exams, $weights, $kkm, $zeroMissing, $closedTasks, $closedQuizzes, $submitted, $attempted) {
            $mineQuiz = $quizzes->get($student->id, collect());
            $mineTask = $tasks->get($student->id, collect());
            $exam = $exams->get($student->id);

            if ($zeroMissing) {
                $doneTasks = $submitted->get($student->id, []);
                $extraTasks = $closedTasks
                    ->reject(fn ($t) => in_array((int) $t->id, $doneTasks, true))
                    ->map(fn ($t) => (object) ['student_id' => $student->id, 'item_id' => $t->id, 'title' => $t->title, 'score' => 0, 'missing' => true]);
                $mineTask = $mineTask->concat($extraTasks)->values();

                $doneQuizzes = $attempted->get($student->id, []);
                $extraQuizzes = $closedQuizzes
                    ->reject(fn ($q) => in_array((int) $q->id, $doneQuizzes, true))
                    ->map(fn ($q) => (object) ['student_id' => $student->id, 'item_id' => $q->id, 'title' => $q->title, 'score' => 0, 'missing' => true]);
                $mineQuiz = $mineQuiz->concat($extraQuizzes)->values();
            }

            $scores = [
                'assignment' => $mineTask->isEmpty() ? null : (float) $mineTask->avg(fn ($r) => (float) $r->score),
                'quiz' => $mineQuiz->isEmpty() ? null : (float) $mineQuiz->avg(fn ($r) => (float) $r->score),
                'uts' => $exam?->uts === null ? null : (float) $exam->uts,
                'uas' => $exam?->uas === null ? null : (float) $exam->uas,
            ];

            $summary = GradeCalculator::summary($scores, $weights);

            return [
                'id' => $student->id,
                'name' => $student->name,
                'scores' => $scores,
                'tasks' => $mineTask,
                'quizzes' => $mineQuiz,
                'final' => $summary['final'],
                'complete' => $summary['complete'],
                'predicate' => GradeCalculator::predicate($summary['final'], $kkm),
                'below_kkm' => $summary['final'] !== null && $summary['final'] < $kkm,
            ];
        });

        return ['weights' => $weights, 'kkm' => $kkm, 'zero_missing' => $zeroMissing, 'rows' => $rows];
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Student/GradeController.php' @'
<?php

namespace App\Http\Controllers\Student;

use App\Support\Gradebook;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GradeController extends StudentController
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

        $subjects = [];
        foreach ($labels as $id => $label) {
            $book = Gradebook::forAssignment($id);
            $subjects[] = [
                'label' => $label,
                'weights' => $book['weights'],
                'kkm' => $book['kkm'],
                'row' => $book['rows']->firstWhere('id', $user->id),
            ];
        }

        return view('assessment.student.grades', compact('periods', 'period', 'running', 'subjects'));
    }
}
'@

# ---------------------------------------------------------------------------
# Rekap guru: ekspor CSV dan cetak
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Teacher/RecapController.php' @'
<?php

namespace App\Http\Controllers\Teacher;

use App\Models\ExamScore;
use App\Support\Gradebook;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecapController extends TeacherController
{
    public function index(Request $request): View
    {
        [$periods, $period, $ids, $running] = Period::choose(
            $this->teachingAssignmentIds($request, false),
            $request->query('period')
        );

        $labels = $this->assignmentLabels($ids);
        $selected = (int) $request->query('ta');
        $selected = isset($labels[$selected]) ? $selected : array_key_first($labels);

        return view('assessment.recap.index', [
            'periods' => $periods,
            'period' => $period,
            'running' => $running,
            'labels' => $labels,
            'selected' => $selected,
            'book' => $selected ? Gradebook::forAssignment($selected) : null,
        ]);
    }

    /** Simpan nilai UTS dan UAS. Hanya untuk periode yang sedang berjalan. */
    public function storeExams(Request $request, int $assignment): RedirectResponse
    {
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request)), 403);

        $rule = ['nullable', 'numeric', 'between:0,100'];
        $data = $request->validate(
            ['uts' => ['array'], 'uas' => ['array'], 'uts.*' => $rule, 'uas.*' => $rule],
            ['uts.*.between' => 'Nilai UTS harus 0 sampai 100.', 'uas.*.between' => 'Nilai UAS harus 0 sampai 100.']
        );

        $studentIds = DB::table('class_members as cm')
            ->join('teaching_assignments as ta', 'ta.class_id', '=', 'cm.class_id')
            ->where('ta.id', $assignment)
            ->pluck('cm.student_id');

        DB::transaction(function () use ($studentIds, $assignment, $data) {
            foreach ($studentIds as $studentId) {
                $uts = $data['uts'][$studentId] ?? null;
                $uas = $data['uas'][$studentId] ?? null;
                $key = ['teaching_assignment_id' => $assignment, 'student_id' => $studentId];

                if ($uts === null && $uas === null) {
                    ExamScore::where($key)->delete();
                } else {
                    ExamScore::updateOrCreate($key, ['uts' => $uts, 'uas' => $uas]);
                }
            }
        });

        return back()->with('status', 'Nilai UTS dan UAS disimpan.');
    }

    /** Unduh rekap nilai satu kelas-mapel sebagai CSV (boleh untuk semua periode milik guru ini). */
    public function export(Request $request, int $assignment): StreamedResponse
    {
        $this->authorizeOwned($request, $assignment);

        $info = $this->info($assignment);
        $book = Gradebook::forAssignment($assignment);
        $kkm = (int) $book['kkm'];

        $num = fn ($v) => $v === null ? '' : number_format((float) $v, 2, ',', '');
        $name = 'nilai-' . Str::slug($info['subject'] . ' ' . $info['class'] . ' ' . $info['year'] . ' ' . Period::label($info['semester'])) . '.csv';

        $headers = ['No', 'Nama siswa', 'Tugas', 'Quiz', 'UTS', 'UAS', 'Nilai akhir', 'Predikat', 'KKM', 'Status KKM', 'Kelengkapan'];

        return response()->streamDownload(function () use ($book, $kkm, $num, $headers) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';', '"', '\\');

            foreach ($book['rows'] as $i => $row) {
                $s = $row['scores'];

                $line = [
                    $i + 1,
                    $row['name'],
                    $num($s['assignment']),
                    $num($s['quiz']),
                    $num($s['uts']),
                    $num($s['uas']),
                    $num($row['final']),
                    $row['predicate'] ?? '',
                    $kkm,
                    $row['final'] === null ? '-' : ($row['below_kkm'] ? 'Di bawah KKM' : 'Tuntas'),
                    $row['complete'] ? 'Lengkap' : 'Belum lengkap',
                ];

                fputcsv($out, array_map(fn ($v) => $this->cell($v), $line), ';', '"', '\\');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Halaman cetak rekap nilai (gaya khusus cetak, dibuka di tab baru). */
    public function print(Request $request, int $assignment): View
    {
        $this->authorizeOwned($request, $assignment);

        return view('assessment.recap.print', [
            'assignment' => $assignment,
            'info' => $this->info($assignment),
            'book' => Gradebook::forAssignment($assignment),
            'teacher' => $request->user()->name,
            'printedAt' => now(),
        ]);
    }

    /** Penugasan harus milik guru yang login (semua periode). */
    private function authorizeOwned(Request $request, int $assignment): void
    {
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request, false), true), 403);
    }

    private function info(int $id): array
    {
        $row = DB::table('teaching_assignments as ta')
            ->join('classes as c', 'c.id', '=', 'ta.class_id')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->join('academic_years as ay', 'ay.id', '=', 'c.academic_year_id')
            ->where('ta.id', $id)
            ->first(['s.name as subject', 'c.name as class', 'ay.name as year', 'ta.semester']);

        abort_unless($row, 404);

        return [
            'subject' => $row->subject,
            'class' => $row->class,
            'year' => $row->year,
            'semester' => (int) $row->semester,
        ];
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

Write-ProjectFile 'routes/assessment_reports.php' @'
<?php

use App\Http\Controllers\Teacher\GradingWeightController;
use App\Http\Controllers\Teacher\QuizResultController;
use App\Http\Controllers\Teacher\RecapController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:guru'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/quizzes/{quiz}/results', [QuizResultController::class, 'show'])->name('quizzes.results');

    Route::get('/quizzes/{quiz}/attempts/{attempt}', [QuizResultController::class, 'review'])->name('quizzes.review');
    Route::put('/quizzes/{quiz}/attempts/{attempt}', [QuizResultController::class, 'grade'])->name('quizzes.grade');
    Route::put('/recap/{assignment}/exams', [RecapController::class, 'storeExams'])->name('recap.exams');
    Route::get('/recap/{assignment}/export', [RecapController::class, 'export'])->name('recap.export');
    Route::get('/recap/{assignment}/print', [RecapController::class, 'print'])->name('recap.print');

    Route::get('/grading-weights', [GradingWeightController::class, 'index'])->name('weights.index');
    Route::put('/grading-weights/{assignment}', [GradingWeightController::class, 'update'])->name('weights.update');

    Route::get('/recap', [RecapController::class, 'index'])->name('recap.index');
});
'@

Write-ProjectFile 'resources/views/assessment/recap/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Rekap Nilai')
@section('subtitle', 'Isi UTS dan UAS di sini. Nilai tugas dan quiz masuk otomatis.')

@section('content')
    @php $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2); @endphp

    @include('assessment.partials.period')

    @if (! $selected)
        <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
    @else
        <div class="mb-4 flex gap-1 overflow-x-auto">
            @foreach ($labels as $id => $label)
                <a href="{{ route('teacher.recap.index', ['period' => $period, 'ta' => $id]) }}" class="tab {{ $id === $selected ? 'tab-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <form method="POST" action="{{ route('teacher.recap.exams', $selected) }}" class="card">
            @csrf
            @method('PUT')
            <div class="card-head">
                <div>
                    <p class="text-sm text-muted">
                        Bobot:
                        @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                            {{ $name }} {{ $book['weights'][$key] }}%@unless ($loop->last) &middot; @endunless
                        @endforeach
                    </p>
                    <p class="text-sm text-muted">
                        <b class="text-ink">KKM {{ $book['kkm'] }}</b> &middot; Predikat: {{ \App\Support\GradeCalculator::legend($book['kkm']) }}
                    </p>
                    <p class="hint">
                        @if ($book['zero_missing'])
                            Tugas dan quiz yang tidak dikerjakan dihitung 0.
                        @else
                            Tugas dan quiz yang tidak dikerjakan diabaikan dari rata-rata.
                        @endif
                        Nilai akhir "Belum lengkap" berarti masih ada komponen berbobot yang kosong.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('teacher.recap.export', $selected) }}" class="btn btn-ghost btn-sm">Ekspor CSV</a>
                    <a href="{{ route('teacher.recap.print', $selected) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Cetak</a>
                    @if ($running)
                        <a href="{{ route('teacher.weights.index') }}" class="btn btn-ghost btn-sm">Ubah bobot</a>
                    @endif
                </div>
            </div>

            @php $belowCount = $book['rows']->where('below_kkm', true)->count(); @endphp
            @if ($belowCount > 0)
                <p class="notice notice-warning">{{ $belowCount }} siswa memiliki nilai akhir di bawah KKM ({{ $book['kkm'] }}).</p>
            @endif

            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th class="text-right">Tugas</th><th class="text-right">Quiz</th><th>UTS</th><th>UAS</th><th class="text-right">Nilai akhir</th><th>Predikat</th></tr></thead>
                    <tbody>
                        @forelse ($book['rows'] as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}</td>
                                <td class="text-right">{{ $fmt($row['scores']['assignment']) }}</td>
                                <td class="text-right">{{ $fmt($row['scores']['quiz']) }}</td>
                                @foreach (['uts', 'uas'] as $exam)
                                    <td>
                                        @if ($running)
                                            <input type="number" name="{{ $exam }}[{{ $row['id'] }}]" min="0" max="100" step="0.01"
                                                   value="{{ old($exam.'.'.$row['id'], $row['scores'][$exam]) }}" class="input !w-24 !py-1.5"
                                                   aria-label="{{ strtoupper($exam) }} {{ $row['name'] }}">
                                        @else
                                            {{ $fmt($row['scores'][$exam]) }}
                                        @endif
                                    </td>
                                @endforeach
                                <td class="text-right font-bold {{ $row['below_kkm'] ? 'text-[#c92a2f]' : '' }}">
                                    {{ $fmt($row['final']) }}
                                    @unless ($row['complete'])
                                        <span class="badge badge-warning ml-1">Belum lengkap</span>
                                    @endunless
                                </td>
                                <td>
                                    @if ($row['predicate'])
                                        <span class="badge {{ \App\Support\GradeCalculator::predicateBadge($row['predicate']) }}">{{ $row['predicate'] }}</span>
                                        @if ($row['below_kkm'])
                                            <span class="badge badge-danger ml-1">Di bawah KKM</span>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($running && $book['rows']->isNotEmpty())
                <button type="submit" class="btn btn-primary mt-4">Simpan UTS dan UAS</button>
            @endif
        </form>
    @endif
@endsection
'@

Write-ProjectFile 'resources/views/assessment/recap/print.blade.php' @'
@php
    $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2);
    $below = $book['rows']->where('below_kkm', true)->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Rekap Nilai {{ $info['subject'] }} {{ $info['class'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; padding: 24px; font-size: 13px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .meta { margin: 0 0 12px; color: #444; line-height: 1.6; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #888; padding: 6px 8px; text-align: left; }
        th { background: #eee; }
        .num { text-align: right; }
        .low { color: #b00020; font-weight: bold; }
        .small { font-size: 11px; color: #555; margin-top: 10px; }
        .toolbar { margin-bottom: 16px; }
        .toolbar button, .toolbar a { font-size: 14px; padding: 6px 14px; margin-right: 8px; cursor: pointer; }
        .sign { margin-top: 36px; display: flex; justify-content: flex-end; }
        .sign div { width: 220px; text-align: center; }
        @page { margin: 14mm; }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" onclick="window.print()">Cetak</button>
        <a href="{{ route('teacher.recap.index', ['ta' => $assignment]) }}">Kembali ke rekap</a>
    </div>

    <h1>Rekap Nilai {{ $info['subject'] }} - Kelas {{ $info['class'] }}</h1>
    <p class="meta">
        Tahun ajaran {{ $info['year'] }}, semester {{ \App\Support\Period::label($info['semester']) }}<br>
        Guru: {{ $teacher }}<br>
        Bobot:
        @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
            {{ $name }} {{ $book['weights'][$key] }}%@unless ($loop->last), @endunless
        @endforeach
        <br>
        KKM {{ $book['kkm'] }} &middot; Predikat: {{ \App\Support\GradeCalculator::legend($book['kkm']) }}
    </p>

    <table>
        <thead>
            <tr>
                <th style="width:36px">No</th>
                <th>Nama siswa</th>
                <th class="num">Tugas</th>
                <th class="num">Quiz</th>
                <th class="num">UTS</th>
                <th class="num">UAS</th>
                <th class="num">Nilai akhir</th>
                <th>Predikat</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($book['rows'] as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ $fmt($row['scores']['assignment']) }}</td>
                    <td class="num">{{ $fmt($row['scores']['quiz']) }}</td>
                    <td class="num">{{ $fmt($row['scores']['uts']) }}</td>
                    <td class="num">{{ $fmt($row['scores']['uas']) }}</td>
                    <td class="num {{ $row['below_kkm'] ? 'low' : '' }}">{{ $fmt($row['final']) }}</td>
                    <td>{{ $row['predicate'] ?? '-' }}</td>
                    <td>
                        @if ($row['final'] === null)
                            -
                        @elseif ($row['below_kkm'])
                            <span class="low">Di bawah KKM</span>
                        @else
                            Tuntas
                        @endif
                        @unless ($row['complete'])
                            (belum lengkap)
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="9">Belum ada siswa di kelas ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="small">
        {{ $book['rows']->count() }} siswa &middot; {{ $below }} di bawah KKM.
        @if ($book['zero_missing'])
            Tugas dan quiz yang tidak dikerjakan dihitung 0.
        @else
            Tugas dan quiz yang tidak dikerjakan diabaikan dari rata-rata.
        @endif
        Dicetak {{ $printedAt->format('d M Y H:i') }}.
    </p>

    <div class="sign">
        <div>
            Guru mata pelajaran,<br><br><br><br>
            ( {{ $teacher }} )
        </div>
    </div>
</body>
</html>
'@

Write-ProjectFile 'resources/views/assessment/student/grades.blade.php' @'
@extends('layouts.app')

@section('title', 'Nilai Saya')
@section('subtitle', 'Nilai akhir dihitung dari komponen yang sudah dinilai.')

@section('content')
    @php $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2); @endphp

    @include('assessment.partials.period')

    <div class="space-y-4">
        @forelse ($subjects as $subject)
            @php $row = $subject['row']; @endphp
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ $subject['label'] }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($row['complete'])
                            <span class="badge badge-warning">Belum lengkap</span>
                        @endunless
                        <span class="badge badge-muted">KKM {{ $subject['kkm'] }}</span>
                        @if ($row['predicate'])
                            <span class="badge {{ \App\Support\GradeCalculator::predicateBadge($row['predicate']) }}">Predikat {{ $row['predicate'] }}</span>
                        @endif
                        @if ($row['below_kkm'])
                            <span class="badge badge-danger">Di bawah KKM</span>
                        @endif
                        <span class="badge badge-primary text-sm">Nilai akhir {{ $fmt($row['final']) }}</span>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                        <div class="rounded-xl bg-canvas p-4">
                            <div class="stat-label">{{ $name }} &middot; {{ $subject['weights'][$key] }}%</div>
                            <div class="mt-1 text-xl font-bold">{{ $fmt($row['scores'][$key]) }}</div>
                        </div>
                    @endforeach
                </div>
                @unless ($row['complete'])
                    <p class="hint">Nilai akhir sementara: masih ada komponen berbobot yang belum bernilai.</p>
                @endunless
                @if ($row['below_kkm'])
                    <p class="hint text-[#c92a2f]">Nilai akhirmu masih di bawah KKM {{ $subject['kkm'] }}. Bicarakan dengan gurumu bila perlu remedial.</p>
                @endif
                <p class="hint">Predikat: {{ \App\Support\GradeCalculator::legend($subject['kkm']) }}</p>
                @if ($row['tasks']->isNotEmpty() || $row['quizzes']->isNotEmpty())
                    <details class="mt-4 text-sm">
                        <summary class="cursor-pointer font-semibold text-brand">Rincian tugas dan quiz</summary>
                        <table class="table mt-2">
                            <tbody>
                                @foreach (['Tugas' => $row['tasks'], 'Quiz' => $row['quizzes']] as $kind => $items)
                                    @foreach ($items as $item)
                                        <tr>
                                            <td class="text-muted">{{ $kind }}</td>
                                            <td>
                                                {{ $item->title }}
                                                @if ($item->missing ?? false)
                                                    <span class="badge badge-danger ml-1">Tidak dikerjakan</span>
                                                @endif
                                            </td>
                                            <td class="text-right font-semibold">{{ $fmt($item->score) }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </div>
        @empty
            <div class="card"><p class="empty">Belum ada nilai. Kamu belum terdaftar di kelas mana pun.</p></div>
        @endforelse
    </div>
@endsection
'@

# ---------------------------------------------------------------------------
# Lupa password: permintaan reset ke admin
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Models/Notice.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pemberitahuan untuk satu pengguna (dari admin atau sistem). */
class Notice extends Model
{
    public const TYPES = [
        'grade_reminder' => 'Pengingat nilai',
        'student_warning' => 'Peringatan',
        'password_request' => 'Permintaan reset password',
        'info' => 'Info',
    ];

    protected $fillable = [
        'sender_id', 'recipient_id', 'type', 'title', 'body', 'link', 'meta', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'read_at' => 'datetime',
        ];
    }

    /** Membuat satu pemberitahuan. $recipient boleh User atau id. */
    public static function send(
        User|int $recipient,
        string $type,
        string $title,
        ?string $body = null,
        ?string $link = null,
        ?int $senderId = null,
        ?array $meta = null,
    ): self {
        return self::create([
            'recipient_id' => $recipient instanceof User ? $recipient->id : $recipient,
            'sender_id' => $senderId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'meta' => $meta,
        ]);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function getIsReadAttribute(): bool
    {
        return $this->read_at !== null;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? 'Info';
    }

    /** Tautan hanya dipakai bila alamat internal (diawali satu "/"), supaya tidak jadi open redirect. */
    public function getSafeLinkAttribute(): ?string
    {
        $link = (string) $this->link;

        if ($link === '' || $link[0] !== '/' || str_starts_with($link, '//') || str_contains($link, '\\')) {
            return null;
        }

        return $link;
    }
}
'@

Write-ProjectFile 'resources/views/notices/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Pemberitahuan')
@section('subtitle', 'Pesan dari admin dan sistem untukmu.')

@section('content')
    @php
        $badge = [
            'grade_reminder' => 'badge-warning',
            'student_warning' => 'badge-danger',
            'password_request' => 'badge-warning',
            'info' => 'badge-primary',
        ];
    @endphp

    <div class="card">
        <div class="card-head">
            <div class="flex flex-wrap items-center gap-1">
                <a href="{{ route('notices.index') }}" class="tab {{ $filter === 'all' ? 'tab-active' : '' }}">Semua</a>
                <a href="{{ route('notices.index', ['filter' => 'unread']) }}" class="tab {{ $filter === 'unread' ? 'tab-active' : '' }}">
                    Belum dibaca <span class="ml-1 text-muted">{{ $unread }}</span>
                </a>
            </div>
            @if ($unread > 0)
                <form method="POST" action="{{ route('notices.read-all') }}">
                    @csrf
                    <button type="submit" class="btn btn-soft btn-sm">Tandai semua dibaca</button>
                </form>
            @endif
        </div>

        @forelse ($notices as $notice)
            <div class="list-row items-start">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($notice->is_read)
                            <span class="h-2 w-2 shrink-0 rounded-full bg-brand" title="Belum dibaca"></span>
                        @endunless
                        <span class="{{ $notice->is_read ? 'font-semibold' : 'font-bold' }}">{{ $notice->title }}</span>
                        <span class="badge {{ $badge[$notice->type] ?? 'badge-muted' }}">{{ $notice->type_label }}</span>
                    </div>
                    @if ($notice->body)
                        <p class="mt-1 whitespace-pre-line text-sm text-muted">{{ $notice->body }}</p>
                    @endif
                    <p class="mt-1 text-[12.5px] text-muted">
                        {{ $notice->sender?->name ?? 'Sistem' }} &middot; {{ $notice->created_at->format('d M Y H:i') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    @if ($notice->safe_link)
                        <form method="POST" action="{{ route('notices.read', $notice) }}">
                            @csrf
                            <input type="hidden" name="open" value="1">
                            <button type="submit" class="btn btn-primary btn-sm">Buka</button>
                        </form>
                    @endif
                    @unless ($notice->is_read)
                        <form method="POST" action="{{ route('notices.read', $notice) }}">
                            @csrf
                            <button type="submit" class="btn btn-ghost btn-sm">Tandai dibaca</button>
                        </form>
                    @endunless
                </div>
            </div>
        @empty
            <p class="empty">
                @if ($filter === 'unread')
                    Tidak ada pemberitahuan yang belum dibaca.
                @else
                    Belum ada pemberitahuan.
                @endif
            </p>
        @endforelse

        <div class="mt-4">{{ $notices->links() }}</div>
    </div>
@endsection
'@

Write-ProjectFile 'app/Http/Controllers/ForgotPasswordController.php' @'
<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Lupa password tanpa email: pengguna meminta, semua admin aktif mendapat pemberitahuan.
 * Jawaban ke pengguna selalu sama supaya alamat email yang terdaftar tidak bisa ditebak.
 */
class ForgotPasswordController extends Controller
{
    /** Jeda minimal antar permintaan untuk akun yang sama (jam). */
    private const COOLDOWN_HOURS = 6;

    public function show(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $email = strtolower(trim($data['email']));

        $user = User::whereIn('role', ['guru', 'siswa'])
            ->where('is_active', true)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        // Cache::add hanya berhasil bila belum ada: mencegah admin dibanjiri permintaan berulang.
        if ($user && Cache::add('password-request:' . $user->id, true, now()->addHours(self::COOLDOWN_HOURS))) {
            $link = route('admin.users.index', ['q' => $user->email], false);

            foreach (User::where('role', 'admin')->where('is_active', true)->get() as $admin) {
                Notice::send(
                    $admin,
                    'password_request',
                    'Permintaan reset password',
                    $user->name . ' (' . $user->email . ', ' . $user->role . ") meminta reset password lewat halaman Lupa password.\n"
                        . 'Pastikan peminta benar pemilik akun, lalu tekan Reset password di menu Pengguna dan sampaikan password sementaranya.',
                    $link,
                    null,
                    ['user_id' => $user->id]
                );
            }
        }

        return redirect()->route('password.request')
            ->with('status', 'Jika email terdaftar, permintaan sudah diteruskan ke admin sekolah. Admin akan menghubungimu dan memberikan password sementara.');
    }
}
'@

Write-ProjectFile 'routes/keamanan.php' @'
<?php

use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;

// Lupa password: hanya untuk tamu (belum masuk).
Route::middleware('guest')->group(function () {
    Route::get('/lupa-password', [ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('/lupa-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.request.send');
});

// Ganti password wajib (akun baru atau hasil reset).
Route::middleware('auth')->group(function () {
    Route::get('/ganti-password', [PasswordController::class, 'show'])->name('password.force');
    Route::put('/ganti-password', [PasswordController::class, 'update'])->name('password.force.update');
});
'@

Write-ProjectFile 'resources/views/auth/forgot-password.blade.php' @'
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa Password | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <div class="flex min-h-screen items-center justify-center p-6">
        <div class="w-full max-w-sm">
            <h1 class="text-2xl font-extrabold tracking-tight">Lupa password</h1>
            <p class="mb-6 mt-1 text-sm text-muted">Masukkan email akunmu. Permintaan diteruskan ke admin sekolah, yang akan memberikan password sementara.</p>

            @if (session('status'))
                <div class="notice notice-success" role="status">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="notice notice-error" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('password.request.send') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="label">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input">
                </div>
                <button type="submit" class="btn btn-primary w-full">Kirim Permintaan</button>
            </form>

            <p class="mt-5 text-center text-sm"><a href="{{ route('login') }}" class="font-semibold text-brand hover:underline">&larr; Kembali ke halaman masuk</a></p>
        </div>
    </div>
</body>
</html>
'@

Write-ProjectFile 'resources/views/auth/login.blade.php' @'
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <div class="grid min-h-screen lg:grid-cols-2">
        <div class="hidden flex-col justify-between bg-gradient-to-br from-[#171a33] via-[#262a5c] to-[#4f46e5] p-12 text-white lg:flex">
            <div class="text-lg font-bold">LearnHub <span class="font-medium text-white/60">E-Learning SMA</span></div>
            <div>
                <h2 class="max-w-md text-4xl font-extrabold leading-tight tracking-tight">Belajar, tugas, dan nilai dalam satu tempat.</h2>
                <p class="mt-4 max-w-md text-white/70">Untuk admin, guru, dan siswa.</p>
            </div>
            <p class="text-sm text-white/50">Akun dibuat oleh admin sekolah.</p>
        </div>

        <div class="flex items-center justify-center p-6">
            <div class="w-full max-w-sm">
                <h1 class="text-2xl font-extrabold tracking-tight">Masuk</h1>
                <p class="mb-6 mt-1 text-sm text-muted">Gunakan email dan password dari sekolah.</p>

                <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="email" class="label">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input">
                        @error('email')
                            <p class="error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="password" class="label">Password</label>
                        <input id="password" name="password" type="password" required class="input">
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="remember" class="accent-brand"> Ingat saya
                        </label>
                        <a href="{{ route('password.request') }}" class="text-sm font-semibold text-brand hover:underline">Lupa password?</a>
                    </div>
                    <button type="submit" class="btn btn-primary w-full">Masuk</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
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

- **Admin**: pengguna (import guru dan siswa dari daftar "Nama, email, NIS/NIP", pencarian, reset password), mapel (dengan KKM), tahun ajaran, kelas, penempatan siswa, penugasan guru, tutup semester, kenaikan kelas (opsi salin penugasan guru), pemantauan kelengkapan nilai, absensi (rekap, ekspor, koreksi), peringatan siswa, pemberitahuan, log aktivitas.
- **Guru**: materi (berkas atau YouTube), absensi per pertemuan, tugas, quiz (pilihan ganda dan essay), bobot nilai, rekap nilai dengan UTS/UAS, KKM dan predikat, ekspor CSV dan cetak rekap, checklist kelengkapan nilai, pemberitahuan.
- **Siswa**: materi, tugas, quiz (sekali kerja, ada timer), nilai per periode dengan predikat, absensi sendiri, peringatan dari admin, pemberitahuan.

## KKM dan predikat

Setiap mata pelajaran punya **KKM** (0 sampai 100, bawaan 75) yang diatur admin di menu Mata Pelajaran. Predikat dihitung dari KKM dengan interval = (100 - KKM) / 3:

- **D**: di bawah KKM
- **C**: mulai KKM
- **B**: mulai KKM + interval
- **A**: mulai KKM + 2 x interval

Contoh KKM 75: A >= 91.67, B >= 83.33, C >= 75, D < 75. Nilai akhir di bawah KKM ditandai merah dan berbadge "Di bawah KKM" di Rekap Nilai guru dan Nilai Saya siswa. Predikat untuk nilai yang masih "Belum lengkap" bersifat sementara.

## Ekspor dan cetak rekap nilai

Di halaman Rekap Nilai guru:

- **Ekspor CSV**: berkas UTF-8 dengan BOM, pemisah titik koma, desimal koma, siap dibuka di Excel. Kolom: No, nama, tugas, quiz, UTS, UAS, nilai akhir, predikat, KKM, status KKM, kelengkapan. Sel yang diawali karakter rumus (= + - @) diberi tanda petik agar aman.
- **Cetak**: halaman khusus cetak (A4) berisi kop rekap, tabel nilai, jumlah siswa di bawah KKM, dan kolom tanda tangan guru. Tekan tombol Cetak lalu simpan sebagai PDF bila perlu.
- Guru hanya bisa mengekspor dan mencetak penugasan miliknya sendiri, termasuk periode arsip.

## Keamanan akun

- **Ganti password wajib**: akun yang dibuat admin, hasil import, atau hasil reset password ditandai `must_change_password`. Saat masuk, pengguna diarahkan ke halaman Ganti Password dan tidak bisa membuka halaman lain (kecuali Keluar) sampai password diganti. Akun lama tidak dipaksa.
- **Reset password** (menu Pengguna): admin menekan Reset password, sistem membuat password acak yang ditampilkan SEKALI di layar. Sampaikan ke pengguna; password itu tidak disimpan di log.
- **Lupa password**: di halaman masuk ada tautan "Lupa password?". Pengguna memasukkan email, lalu semua admin aktif menerima pemberitahuan "Permintaan reset password" yang tautannya membuka daftar Pengguna terfilter. Admin memverifikasi pemiliknya dan menekan Reset password. Jawaban ke pengguna selalu sama (tidak membocorkan email terdaftar), satu akun hanya bisa meminta sekali per 6 jam, dan rute dibatasi 5 permintaan per menit.
- **NIS/NIP**: kolom opsional dan unik di form pengguna dan sebagai kolom ketiga import. Bisa dicari di kotak Cari.

## Log aktivitas

Menu admin **Log Aktivitas** mencatat: tutup semester, kenaikan kelas, aktif/nonaktif akun, reset password, import akun, koreksi absensi, dan pencabutan peringatan. Bisa difilter aksi, pelaku/isi, dan tanggal. Catatan tidak bisa diubah atau dihapus lewat aplikasi.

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
- **Salin penugasan guru** (opsional, default mati): menyalin guru dan mapel semester genap ke kelas bernama sama di tahun ajaran baru beserta bobot nilainya. Pratinjau jumlah ditampilkan sebelum dijalankan; guru nonaktif dilewati.

## Peringatan siswa

Menu admin **Peringatan Siswa** (kelompok Kesiswaan).

- **Membuat**: pilih kelas tahun ajaran aktif dulu, lalu siswa, kategori (akademik, absensi, disiplin, lainnya), tingkat (1 ringan, 2 sedang, 3 berat), dan isi peringatan. Siswa otomatis menerima pemberitahuan. Form bisa diisi otomatis lewat alamat `admin/warnings/create?student_id=..&category=..&level=..&message=..`.
- **Memantau**: daftar dengan filter siswa, kelas, kategori, tingkat, dan status. Halaman riwayat per siswa memuat semua peringatan beserta status baca dan pencabutan.
- **Mencabut**: peringatan tidak bisa dihapus. Admin hanya bisa mencabut dengan alasan; peringatan tetap tersimpan di riwayat dan siswa menerima pemberitahuan pencabutan.
- **Siswa** melihat peringatan aktif di dashboard dan di menu Peringatan Saya, lalu menekan "Saya sudah membaca" sebagai tanda terima.

## Absensi

- **Guru** (menu Absensi): buat sesi per pertemuan (nomor, tanggal, topik), isi status tiap siswa (H hadir, S sakit, I izin, A alpa; tombol "Semua hadir"), simpan, lalu **Tutup Absensi**. Setelah ditutup guru tidak bisa mengubah atau menghapus. Periode arsip hanya bisa dilihat. Rekap kehadiran per kelas dan mapel tersedia di tombol Rekap kehadiran.
- **Admin** (menu Absensi, kelompok Kesiswaan): lihat semua data dengan filter tahun ajaran, semester, kelas, mapel, siswa, dan rentang tanggal; rekap per kelas dan per siswa; **Ekspor CSV** (UTF-8 dengan BOM, pemisah titik koma, cocok dibuka di Excel). Panel **Siswa berisiko** menampilkan siswa dengan kehadiran di bawah ambang atau alpa melebihi batas, dengan tombol **Beri peringatan** yang membuka form peringatan terisi otomatis (kategori absensi).
- **Koreksi admin**: hanya untuk sesi yang sudah ditutup, lewat form yang mewajibkan alasan, nama penyetuju, dan referensi persetujuan offline (nomor atau tanggal berita acara). Sistem tidak punya alur persetujuan online: persetujuan terjadi di luar sistem dan admin hanya mencatatnya. Setiap koreksi tersimpan permanen di riwayat (menu Riwayat koreksi) dan di Log Aktivitas, dan catatan yang pernah dikoreksi diberi badge "Dikoreksi admin".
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

Write-ProjectFile 'tests/Feature/GradeReportTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\Gradebook;
use App\Support\GradeCalculator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GradeReportTest extends TestCase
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

    /** Matematika X-1 milik guru contoh. Siswa Contoh punya nilai tugas 85, bobot 40/60/0/0. */
    private function ta(): TeachingAssignment
    {
        return TeachingAssignment::orderBy('id')->firstOrFail();
    }

    private function setKkm(int $kkm): void
    {
        Subject::where('id', $this->ta()->subject_id)->update(['kkm' => $kkm]);
    }

    private function baris(): array
    {
        return Gradebook::forAssignment($this->ta()->id)['rows']
            ->firstWhere('id', $this->user('siswa@sekolah.test')->id);
    }

    public function test_predikat_berdasarkan_kkm(): void
    {
        $this->assertSame('A', GradeCalculator::predicate(95.0, 75));
        $this->assertSame('B', GradeCalculator::predicate(85.0, 75));
        $this->assertSame('C', GradeCalculator::predicate(76.0, 75));
        $this->assertSame('D', GradeCalculator::predicate(74.99, 75));
        $this->assertNull(GradeCalculator::predicate(null, 75));
        $this->assertSame('D', GradeCalculator::predicate(85.0, 90));
        $this->assertSame('A', GradeCalculator::predicate(100.0, 100));
        $this->assertSame('A >= 91.67 | B >= 83.33 | C >= 75 | D < 75', GradeCalculator::legend(75));
    }

    public function test_kkm_bawaan_mapel_lama_adalah_75(): void
    {
        $this->assertSame(75, (int) Subject::where('code', 'MTK')->value('kkm'));
        $this->assertSame(75, Gradebook::forAssignment($this->ta()->id)['kkm']);
    }

    public function test_admin_mengatur_kkm_dengan_validasi(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $subject = Subject::where('code', 'MTK')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.subjects.index'))->assertOk()->assertSee('KKM');
        $this->actingAs($admin)->get(route('admin.subjects.edit', $subject))->assertOk()->assertSee('KKM (0 sampai 100)');

        $this->actingAs($admin)->put(route('admin.subjects.update', $subject), ['name' => $subject->name, 'code' => $subject->code, 'kkm' => 101])
            ->assertSessionHasErrors('kkm');
        $this->actingAs($admin)->put(route('admin.subjects.update', $subject), ['name' => $subject->name, 'code' => $subject->code, 'kkm' => ''])
            ->assertSessionHasErrors('kkm');

        $this->actingAs($admin)->put(route('admin.subjects.update', $subject), ['name' => $subject->name, 'code' => $subject->code, 'kkm' => 80])
            ->assertRedirect(route('admin.subjects.index'));
        $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'kkm' => 80]);

        $this->actingAs($admin)->post(route('admin.subjects.store'), ['name' => 'Sejarah', 'code' => 'SEJ', 'kkm' => 70])
            ->assertRedirect(route('admin.subjects.index'));
        $this->assertDatabaseHas('subjects', ['code' => 'SEJ', 'kkm' => 70]);
    }

    public function test_nilai_di_bawah_kkm_ditandai(): void
    {
        $this->assertSame('B', $this->baris()['predicate']);
        $this->assertFalse($this->baris()['below_kkm']);

        $this->setKkm(90);

        $this->assertSame('D', $this->baris()['predicate']);
        $this->assertTrue($this->baris()['below_kkm']);
    }

    public function test_rekap_guru_dan_nilai_siswa_menampilkan_kkm_dan_predikat(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($guru)->get(route('teacher.recap.index', ['ta' => $this->ta()->id]))
            ->assertOk()->assertSee('KKM 75')->assertSee('Predikat')->assertSee('Ekspor CSV')->assertDontSee('Di bawah KKM');

        $this->actingAs($siswa)->get(route('student.grades.index'))
            ->assertOk()->assertSee('KKM 75')->assertSee('Predikat B')->assertDontSee('Di bawah KKM');

        $this->setKkm(90);

        $this->actingAs($guru)->get(route('teacher.recap.index', ['ta' => $this->ta()->id]))
            ->assertOk()->assertSee('Di bawah KKM')->assertSee('di bawah KKM (90)');

        $this->actingAs($siswa)->get(route('student.grades.index'))
            ->assertOk()->assertSee('Di bawah KKM')->assertSee('Predikat D');
    }

    public function test_ekspor_csv_rekap_nilai(): void
    {
        $guru = $this->user('guru@sekolah.test');

        $content = $this->actingAs($guru)->get(route('teacher.recap.export', $this->ta()->id))
            ->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('Nilai akhir', $content);
        $this->assertStringContainsString('Siswa Contoh', $content);
        $this->assertStringContainsString('85,00;;;;85,00;B;75;Tuntas', $content);

        $this->setKkm(90);

        $content = $this->actingAs($guru)->get(route('teacher.recap.export', $this->ta()->id))->streamedContent();
        $this->assertStringContainsString(';D;90;', $content);
        $this->assertStringContainsString('Di bawah KKM', $content);
    }

    public function test_ekspor_mencegah_injeksi_rumus(): void
    {
        $this->user('budi@sekolah.test')->update(['name' => '=CMD()']);

        $content = $this->actingAs($this->user('guru@sekolah.test'))
            ->get(route('teacher.recap.export', $this->ta()->id))->streamedContent();

        $this->assertStringContainsString("'=CMD()", $content);
    }

    public function test_ekspor_dan_cetak_hanya_untuk_guru_pemilik(): void
    {
        $lain = User::create(['name' => 'Guru Lain', 'email' => 'lain@sekolah.test', 'role' => 'guru', 'is_active' => true, 'password' => 'rahasia123']);
        $id = $this->ta()->id;

        $this->actingAs($lain)->get(route('teacher.recap.export', $id))->assertForbidden();
        $this->actingAs($lain)->get(route('teacher.recap.print', $id))->assertForbidden();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('teacher.recap.export', $id))->assertForbidden();
        $this->actingAs($this->user('admin@sekolah.test'))->get(route('teacher.recap.print', $id))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('teacher.recap.export', $id))->assertRedirect('/login');
    }

    public function test_halaman_cetak(): void
    {
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('teacher.recap.print', $this->ta()->id))
            ->assertOk()
            ->assertSee('Rekap Nilai Matematika - Kelas X-1')
            ->assertSee('Siswa Contoh')
            ->assertSee('KKM 75')
            ->assertSee('Predikat')
            ->assertSee('window.print', false)
            ->assertSee('Guru mata pelajaran');
    }
}
'@

Write-ProjectFile 'tests/Feature/ForgotPasswordTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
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

    private function permintaan()
    {
        return Notice::where('type', 'password_request');
    }

    public function test_halaman_lupa_password_dan_tautan_di_login(): void
    {
        $this->get('/login')->assertOk()->assertSee('Lupa password?');
        $this->get(route('password.request'))->assertOk()->assertSee('Lupa password')->assertSee('Kirim Permintaan');
    }

    public function test_permintaan_diteruskan_ke_admin(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        $notice = $this->permintaan()->where('recipient_id', $admin->id)->firstOrFail();
        $this->assertStringContainsString('Siswa Contoh', $notice->body);
        $this->assertStringContainsString('siswa@sekolah.test', $notice->body);
        $this->assertSame($siswa->id, (int) $notice->meta['user_id']);
        $this->assertStringStartsWith('/admin/users?q=', (string) $notice->safe_link);

        $this->actingAs($admin)->get(route('notices.index'))
            ->assertOk()->assertSee('Permintaan reset password');

        // Tautan di pemberitahuan membuka daftar pengguna yang sudah terfilter.
        $this->actingAs($admin)->post(route('notices.read', $notice), ['open' => 1])
            ->assertRedirect($notice->safe_link);
        $this->actingAs($admin)->get($notice->safe_link)
            ->assertOk()->assertSee('Siswa Contoh')->assertSee('Reset password')->assertDontSee('Budi Santoso');
    }

    public function test_email_huruf_besar_tetap_dikenali(): void
    {
        $this->post(route('password.request.send'), ['email' => 'GURU@Sekolah.Test'])->assertSessionHas('status');

        $this->assertSame(1, $this->permintaan()->count());
    }

    public function test_permintaan_berulang_dibatasi(): void
    {
        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test']);
        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test'])->assertSessionHas('status');

        $this->assertSame(1, $this->permintaan()->count());
    }

    public function test_email_tidak_terdaftar_atau_nonaktif_tidak_membocorkan_apa_pun(): void
    {
        $respons = $this->post(route('password.request.send'), ['email' => 'tidakada@sekolah.test']);
        $respons->assertRedirect(route('password.request'));
        $pesanTakAda = session('status');

        $this->user('budi@sekolah.test')->update(['is_active' => false]);
        $this->post(route('password.request.send'), ['email' => 'budi@sekolah.test'])->assertSessionHas('status');
        $pesanNonaktif = session('status');

        $this->post(route('password.request.send'), ['email' => 'siswa@sekolah.test']);
        $pesanAda = session('status');

        $this->assertSame($pesanTakAda, $pesanNonaktif);
        $this->assertSame($pesanTakAda, $pesanAda);
        $this->assertSame(1, $this->permintaan()->count());
    }

    public function test_admin_tidak_bisa_meminta_lewat_halaman_ini(): void
    {
        $this->post(route('password.request.send'), ['email' => 'admin@sekolah.test'])->assertSessionHas('status');

        $this->assertSame(0, $this->permintaan()->count());
    }

    public function test_validasi_email(): void
    {
        $this->post(route('password.request.send'), [])->assertSessionHasErrors('email');
        $this->post(route('password.request.send'), ['email' => 'bukan-email'])->assertSessionHasErrors('email');
    }

    public function test_pengguna_yang_sudah_masuk_tidak_perlu_halaman_ini(): void
    {
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('password.request'))->assertRedirect();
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
    Write-Host 'Fase ini menjalankan 1 migration baru (kolom kkm di tabel subjects).' -ForegroundColor Yellow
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
Write-Host '=== FASE 5b SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'CATATAN:' -ForegroundColor Yellow
Write-Host '  - .env tidak disentuh.'
Write-Host '  - Semua mapel lama otomatis ber-KKM 75. Atur per mapel di menu Mata Pelajaran.'
Write-Host '  - Tombol baru di Rekap Nilai guru: Ekspor CSV dan Cetak.'
Write-Host '  - Halaman masuk punya tautan Lupa password? (permintaan masuk ke Pemberitahuan semua admin).'