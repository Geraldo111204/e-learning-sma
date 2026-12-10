<#
  FASE 1a - B1 (import guru/siswa), B2 (mojibake), B3 (finalisasi quiz otomatis),
            B5 (locale id), B12 (kosmetik), T1, T3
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

$root = (Get-Location).Path
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
$backupRoot = Join-Path $root ('_backup_fase1a_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

function Remove-ProjectFile([string]$Path) {
    $full = Join-Path $root $Path
    if (Test-Path -LiteralPath $full) {
        Backup-ProjectFile $Path
        Remove-Item -LiteralPath $full -Force
        Write-Host "DEL  $Path"
    } else {
        Write-Host "SKIP $Path (sudah tidak ada)"
    }
}

function Invoke-Step([string]$Label, [scriptblock]$Cmd) {
    Write-Host ">> $Label" -ForegroundColor Cyan
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $Cmd } finally { $ErrorActionPreference = $old }
    if ($LASTEXITCODE -ne 0) { throw "Langkah gagal: $Label (kode $LASTEXITCODE)" }
}

Write-Host '=== FASE 1a: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# B1: import guru / siswa
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/UserImportController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Import banyak akun sekaligus untuk role guru atau siswa. */
class UserImportController extends Controller
{
    private const ROLES = ['guru', 'siswa'];

    public function create(string $role)
    {
        $this->ensureRole($role);

        return view('admin.users.import', [
            'role' => $role,
            'classes' => $role === 'siswa'
                ? Classroom::whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                    ->orderBy('grade_level')->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function store(Request $request, string $role): RedirectResponse
    {
        $this->ensureRole($role);

        $rules = [
            'rows' => ['required', 'string', 'max:200000'],
            'password' => ['required', 'string', 'min:8'],
        ];

        // Penempatan kelas hanya berlaku untuk siswa.
        if ($role === 'siswa') {
            $rules['class_id'] = ['nullable', 'exists:classes,id'];
        }

        $data = $request->validate($rules, [
            'rows.required' => 'Tempel daftar ' . $role . ' dulu.',
            'password.required' => 'Password awal wajib diisi.',
            'password.min' => 'Password awal minimal 8 karakter.',
        ]);

        $users = [];
        $errors = [];

        foreach (preg_split('/\R/', trim($data['rows'])) as $number => $line) {
            if (trim($line) === '') {
                continue;
            }

            // Mendukung pemisah koma, titik koma, atau tab (salinan langsung dari Excel).
            $parts = array_map('trim', preg_split('/[,;\t]/', $line));
            $row = ['name' => $parts[0] ?? '', 'email' => strtolower($parts[1] ?? '')];

            $check = Validator::make($row, [
                'name' => ['required', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            ], [
                'name.required' => 'nama kosong',
                'name.max' => 'nama terlalu panjang',
                'email.required' => 'email kosong',
                'email.email' => 'format email tidak valid',
                'email.max' => 'email terlalu panjang',
                'email.unique' => 'email sudah terpakai',
            ]);

            if ($check->fails()) {
                $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): ' . $check->errors()->first() . '. Format: "Nama, email".';
                continue;
            }

            if (isset($users[$row['email']])) {
                $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): email dobel di daftar ini.';
                continue;
            }

            $users[$row['email']] = $row;
        }

        // Semua atau tidak sama sekali, supaya admin tidak bingung mana yang sudah masuk.
        if ($errors) {
            throw ValidationException::withMessages(['rows' => $errors]);
        }

        DB::transaction(function () use ($users, $data, $role) {
            $ids = [];
            foreach ($users as $user) {
                $ids[] = User::create($user + ['role' => $role, 'is_active' => true, 'password' => $data['password']])->id;
            }

            if ($role === 'siswa' && ! empty($data['class_id'])) {
                Classroom::findOrFail($data['class_id'])->students()->attach($ids);
            }
        });

        return redirect()->route('admin.users.index', ['role' => $role])
            ->with('success', count($users) . ' ' . $role . ' berhasil diimpor.');
    }

    private function ensureRole(string $role): void
    {
        abort_unless(in_array($role, self::ROLES, true), 404);
    }
}
'@

Remove-ProjectFile 'app/Http/Controllers/Admin/StudentImportController.php'

Write-ProjectFile 'resources/views/admin/users/import.blade.php' @'
@extends('layouts.app')

@section('title', 'Import '.($role === 'guru' ? 'Guru' : 'Siswa'))
@section('subtitle', 'Daftarkan banyak '.$role.' sekaligus.')

@section('content')
    <div class="max-w-2xl">
        <a href="{{ route('admin.users.index', ['role' => $role]) }}" class="btn btn-ghost btn-sm mb-4">&larr; Daftar pengguna</a>
        <form method="POST" action="{{ route('admin.users.import.store', $role) }}" class="card space-y-4">
            @csrf
            <div>
                <label class="label">Daftar {{ $role }}</label>
                <textarea name="rows" rows="10" class="input font-mono" required
                          placeholder="{{ $role === 'guru' ? 'Pak Andi Wijaya, andi@sekolah.test&#10;Bu Bunga Sari, bunga@sekolah.test' : 'Andi Wijaya, andi@sekolah.test&#10;Bunga Sari, bunga@sekolah.test' }}">{{ old('rows') }}</textarea>
                <p class="hint">Satu {{ $role }} per baris: nama lalu email. Pemisah koma, titik koma, atau tab (dua kolom dari Excel bisa langsung ditempel). Bila ada baris salah, tidak ada yang disimpan.</p>
            </div>
            <div class="grid gap-4 {{ $role === 'siswa' ? 'sm:grid-cols-2' : '' }}">
                @if ($role === 'siswa')
                    <div>
                        <label class="label">Langsung tempatkan di kelas</label>
                        <select name="class_id" class="input">
                            <option value="">Nanti saja</option>
                            @foreach ($classes as $class)
                                <option value="{{ $class->id }}" @selected(old('class_id') == $class->id)>{{ $class->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div>
                    <label class="label">Password awal</label>
                    <input type="text" name="password" class="input" minlength="8" required value="{{ old('password') }}">
                    <p class="hint">Minta {{ $role }} menggantinya di menu Profil.</p>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Import {{ $role === 'guru' ? 'Guru' : 'Siswa' }}</button>
        </form>
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/admin/users/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Pengguna')
@section('subtitle', 'Kelola akun guru dan siswa.')

@section('content')
    @php
        $tabs = [null => 'Semua', 'guru' => 'Guru', 'siswa' => 'Siswa'];
    @endphp

    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <div class="flex items-center gap-2 flex-wrap">
                @foreach ($tabs as $value => $label)
                    <a href="{{ route('admin.users.index', $value ? ['role' => $value] : []) }}"
                       class="font-bold text-[13px] px-3.5 py-1.5 rounded-full {{ $role === $value ? 'bg-[#4f46e5] text-white' : 'bg-[#eef0ff] text-brand' }}">{{ $label }}</a>
                @endforeach
                <span class="text-muted font-bold text-[13px] ml-1">{{ $users->total() }} akun</span>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($role === null || $role === 'guru')
                    <a href="{{ route('admin.users.import', 'guru') }}" class="btn btn-ghost">Import guru</a>
                @endif
                @if ($role === null || $role === 'siswa')
                    <a href="{{ route('admin.users.import', 'siswa') }}" class="btn btn-ghost">Import siswa</a>
                @endif
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary">+ Tambah</a>
            </div>
        </div>

        @if ($users->isEmpty())
            <p class="empty">Belum ada pengguna.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                <td class="font-semibold">{{ $user->name }}</td>
                                <td class="text-muted">{{ $user->email }}</td>
                                <td><span class="badge badge-primary">{{ $user->role }}</span></td>
                                <td>
                                    @if ($user->is_active)
                                        <span class="badge badge-success">Aktif</span>
                                    @else
                                        <span class="badge badge-muted">Nonaktif</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.users.edit', $user) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.users.toggle', $user) }}"
                                              data-confirm="{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ $user->name }}?">
                                            @csrf
                                            @method('PATCH')
                                            @if ($user->is_active)
                                                <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                            @else
                                                <button type="submit" class="btn btn-soft btn-sm">Aktifkan</button>
                                            @endif
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $users->links() }}</div>
        @endif
    </div>
@endsection
'@

Write-ProjectFile 'routes/admin.php' @'
<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\ClassroomController;
use App\Http\Controllers\Admin\ClassStudentController;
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

# T3: dashboard admin memanggil route import (sekarang berparameter), ditulis ulang lengkap.
Write-ProjectFile 'app/Http/Controllers/DashboardController.php' @'
<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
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

        return view('dashboards.admin', compact('year', 'classes', 'teachers', 'students', 'subjects', 'unplaced', 'steps'));
    }

    public function guru(Request $request)
    {
        $assignments = TeachingAssignment::where('teacher_id', $request->user()->id)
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

        return view('dashboards.guru', [
            'year' => Period::active(),
            'assignments' => $assignments,
            'studentCount' => $assignments->unique('class_id')->sum(fn ($ta) => $ta->classroom->students_count),
            'toGrade' => $toGrade,
            'essays' => $essays,
            'drafts' => $drafts,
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

# ---------------------------------------------------------------------------
# B12: kosmetik dashboard admin (+ perbaikan karakter centang)
# ---------------------------------------------------------------------------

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

# ---------------------------------------------------------------------------
# B3 (+T1): finalisasi quiz bersama, command, scheduler
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Support/QuizFinalizer.php' @'
<?php

namespace App\Support;

use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Satu sumber logika batas waktu dan finalisasi percobaan quiz (dipakai controller siswa dan command terjadwal). */
class QuizFinalizer
{
    /** Toleransi keterlambatan kirim jawaban (detik) setelah waktu habis. */
    public const GRACE_SECONDS = 60;

    /** Batas akhir pengerjaan: yang lebih awal antara durasi dan waktu tutup quiz. */
    public static function deadline(QuizAttempt $attempt, Quiz $quiz): CarbonInterface
    {
        $byDuration = $attempt->started_at->copy()->addMinutes($quiz->duration_minutes);

        return $byDuration->lt($quiz->end_at) ? $byDuration : $quiz->end_at->copy();
    }

    public static function isExpired(QuizAttempt $attempt, Quiz $quiz): bool
    {
        return now()->gt(self::deadline($attempt, $quiz)->addSeconds(self::GRACE_SECONDS));
    }

    /**
     * Menyimpan jawaban. Pilihan ganda dinilai otomatis (kebenaran selalu dibaca
     * dari database); bila ada essay terisi, nilai menunggu guru.
     */
    public static function finalize(QuizAttempt $attempt, Quiz $quiz, array $answers, array $essays = []): void
    {
        DB::transaction(function () use ($attempt, $quiz, $answers, $essays) {
            $locked = QuizAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (! $locked || $locked->submitted_at) {
                return;
            }

            $questions = $quiz->questions()->get(['id', 'type']);
            $options = QuizOption::whereIn('question_id', $questions->pluck('id'))
                ->get(['id', 'question_id', 'is_correct'])
                ->keyBy('id');

            foreach ($answers as $questionId => $optionId) {
                $option = $options->get((int) $optionId);

                // Pilihan harus ada di quiz ini dan memang milik soal yang dijawab.
                if (! $option || $option->question_id !== (int) $questionId) {
                    continue;
                }

                QuizAnswer::create([
                    'quiz_attempt_id' => $locked->id,
                    'question_id' => $option->question_id,
                    'quiz_option_id' => $option->id,
                    'is_correct' => $option->is_correct,
                ]);
            }

            foreach ($questions->where('type', 'essay') as $question) {
                $text = trim((string) ($essays[$question->id] ?? ''));

                if ($text !== '') {
                    QuizAnswer::create([
                        'quiz_attempt_id' => $locked->id,
                        'question_id' => $question->id,
                        'essay_text' => $text,
                    ]);
                }
            }

            $locked->update(['submitted_at' => now()]);
            QuizScore::refresh($locked);
        });
    }

    /** Menutup semua percobaan yang waktunya habis tetapi belum dikirim. Mengembalikan jumlah yang diproses. */
    public static function finalizeExpired(): int
    {
        $count = 0;

        QuizAttempt::whereNull('submitted_at')
            ->with('quiz')
            ->chunkById(100, function ($attempts) use (&$count) {
                foreach ($attempts as $attempt) {
                    if ($attempt->quiz && self::isExpired($attempt, $attempt->quiz)) {
                        self::finalize($attempt, $attempt->quiz, []);
                        $count++;
                    }
                }
            });

        return $count;
    }
}
'@

Write-ProjectFile 'app/Console/Commands/FinalizeExpiredQuizzes.php' @'
<?php

namespace App\Console\Commands;

use App\Support\QuizFinalizer;
use Illuminate\Console\Command;

class FinalizeExpiredQuizzes extends Command
{
    protected $signature = 'quizzes:finalize-expired';

    protected $description = 'Tutup otomatis percobaan quiz yang waktunya habis tetapi belum dikirim siswa';

    public function handle(): int
    {
        $count = QuizFinalizer::finalizeExpired();

        $this->info($count . ' percobaan quiz kedaluwarsa ditutup.');

        return self::SUCCESS;
    }
}
'@

Write-ProjectFile 'routes/console.php' @'
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Menutup percobaan quiz yang waktunya habis (scheduler harus berjalan tiap menit).
Schedule::command('quizzes:finalize-expired')->everyMinute()->withoutOverlapping();
'@

Write-ProjectFile 'app/Http/Controllers/Student/ExamController.php' @'
<?php

namespace App\Http\Controllers\Student;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Support\QuizFinalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);
        $assignmentIds = $this->myAssignmentIds($user->id);

        $quizzes = Quiz::query()
            ->where('is_published', true)
            ->whereIn('teaching_assignment_id', $assignmentIds)
            ->orderBy('start_at')
            ->get();

        $attempts = QuizAttempt::where('student_id', $user->id)
            ->whereIn('quiz_id', $quizzes->pluck('id'))
            ->get()
            ->keyBy('quiz_id');

        // Percobaan yang waktunya sudah habis tapi belum dikirim ditutup otomatis.
        foreach ($quizzes as $quiz) {
            $attempt = $attempts->get($quiz->id);
            if ($attempt && ! $attempt->submitted_at && QuizFinalizer::isExpired($attempt, $quiz)) {
                QuizFinalizer::finalize($attempt, $quiz, []);
                $attempt->refresh();
            }
        }

        $labels = $this->assignmentLabels($assignmentIds);
        $now = now();

        $rows = $quizzes->map(function (Quiz $quiz) use ($attempts, $labels, $now) {
            $attempt = $attempts->get($quiz->id);

            if ($attempt && $attempt->submitted_at) {
                $state = 'done';
            } elseif ($attempt) {
                $state = 'in_progress';
            } elseif ($now->lt($quiz->start_at)) {
                $state = 'upcoming';
            } elseif ($now->gt($quiz->end_at)) {
                $state = 'closed';
            } else {
                $state = 'open';
            }

            return [
                'quiz' => $quiz,
                'attempt' => $attempt,
                'state' => $state,
                'label' => $labels[$quiz->teaching_assignment_id] ?? '-',
            ];
        });

        return view('assessment.student.index', ['rows' => $rows]);
    }

    public function start(Request $request, Quiz $quiz): RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();

        if (! $attempt) {
            $now = now();

            // Quiz periode arsip tidak boleh dimulai lagi.
            if (! in_array($quiz->teaching_assignment_id, $this->myAssignmentIds($user->id))) {
                return back()->withErrors(['quiz' => 'Quiz ini berasal dari periode yang sudah ditutup.']);
            }

            if ($now->lt($quiz->start_at) || $now->gt($quiz->end_at)) {
                return back()->withErrors(['quiz' => 'Quiz ini sedang tidak dibuka.']);
            }

            if (! $quiz->questions()->exists()) {
                return back()->withErrors(['quiz' => 'Quiz ini belum memiliki soal.']);
            }

            try {
                $attempt = QuizAttempt::create([
                    'quiz_id' => $quiz->id,
                    'student_id' => $user->id,
                    'started_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Klik ganda: percobaan sudah dibuat oleh permintaan pertama.
                $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->firstOrFail();
            }
        }

        return redirect()->route($attempt->submitted_at ? 'student.quizzes.result' : 'student.quizzes.take', $quiz);
    }

    public function take(Request $request, Quiz $quiz): View|RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();

        if (! $attempt) {
            return redirect()->route('student.quizzes.index')
                ->withErrors(['quiz' => 'Mulai quiz dari daftar quiz terlebih dahulu.']);
        }

        if ($attempt->submitted_at) {
            return redirect()->route('student.quizzes.result', $quiz);
        }

        if (QuizFinalizer::isExpired($attempt, $quiz)) {
            QuizFinalizer::finalize($attempt, $quiz, []);

            return redirect()->route('student.quizzes.result', $quiz)
                ->with('status', 'Waktu pengerjaan sudah habis.');
        }

        // Kunci jawaban (is_correct) sengaja tidak dikirim ke halaman siswa.
        $questions = $quiz->questions()
            ->orderBy('sort_order')
            ->with(['options' => fn ($query) => $query->select('id', 'question_id', 'option_text')->orderBy('id')])
            ->get();

        $remaining = max(0, QuizFinalizer::deadline($attempt, $quiz)->timestamp - now()->timestamp);

        return view('assessment.student.take', [
            'quiz' => $quiz,
            'questions' => $questions,
            'remaining' => $remaining,
        ]);
    }

    public function submit(Request $request, Quiz $quiz): RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();
        abort_unless($attempt, 404);

        if ($attempt->submitted_at) {
            return redirect()->route('student.quizzes.result', $quiz);
        }

        $validated = $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*' => ['integer'],
            'essays' => ['nullable', 'array'],
            'essays.*' => ['nullable', 'string', 'max:5000'],
        ]);

        $late = QuizFinalizer::isExpired($attempt, $quiz);
        QuizFinalizer::finalize(
            $attempt,
            $quiz,
            $late ? [] : ($validated['answers'] ?? []),
            $late ? [] : ($validated['essays'] ?? []),
        );

        return redirect()
            ->route('student.quizzes.result', $quiz)
            ->with('status', $late
                ? 'Waktu pengerjaan sudah habis, jawaban tidak dihitung.'
                : 'Jawaban terkirim.');
    }

    public function result(Request $request, Quiz $quiz): View|RedirectResponse
    {
        $user = $this->authorizeQuiz($request, $quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $user->id)->first();
        abort_unless($attempt, 404);

        if (! $attempt->submitted_at && QuizFinalizer::isExpired($attempt, $quiz)) {
            QuizFinalizer::finalize($attempt, $quiz, []);
            $attempt->refresh();
        }

        if (! $attempt->submitted_at) {
            return redirect()->route('student.quizzes.take', $quiz);
        }

        return view('assessment.student.result', [
            'quiz' => $quiz,
            'attempt' => $attempt,
            'total' => $quiz->questions()->count(),
            'choiceTotal' => $quiz->questions()->where('type', 'pg')->count(),
            'correct' => $attempt->answers()->where('is_correct', true)->count(),
        ]);
    }
}
'@

# ---------------------------------------------------------------------------
# B5: locale Indonesia
# ---------------------------------------------------------------------------

Write-ProjectFile 'config/app.php' @'
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name / Environment / Debug / URL
    |--------------------------------------------------------------------------
    */

    'name' => env('APP_NAME', 'Laravel'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Zona waktu dan bahasa
    |--------------------------------------------------------------------------
    |
    | Bahasa bawaan Indonesia. Pesan validasi ada di lang/id.
    |
    */

    'timezone' => 'Asia/Jakarta',

    'locale' => env('APP_LOCALE', 'id'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'id'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'id_ID'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
'@

Write-ProjectFile '.env.example' @'
APP_NAME=Laravel
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost

APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_FAKER_LOCALE=id_ID

APP_MAINTENANCE_DRIVER=file
# APP_MAINTENANCE_STORE=database

# PHP_CLI_SERVER_WORKERS=4

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=debug

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=e_learning_sma
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database

CACHE_STORE=database
# CACHE_PREFIX=

MEMCACHED_HOST=127.0.0.1

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

MAIL_MAILER=log
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="${APP_NAME}"

AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=
AWS_USE_PATH_STYLE_ENDPOINT=false

VITE_APP_NAME="${APP_NAME}"
'@

Write-ProjectFile 'phpunit.xml' @'
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true"
>
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Feature">
            <directory>tests/Feature</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>app</directory>
        </include>
    </source>
    <php>
        <env name="APP_ENV" value="testing"/>
        <env name="APP_LOCALE" value="id"/>
        <env name="APP_FALLBACK_LOCALE" value="id"/>
        <env name="APP_MAINTENANCE_DRIVER" value="file"/>
        <env name="BCRYPT_ROUNDS" value="4"/>
        <env name="BROADCAST_CONNECTION" value="null"/>
        <env name="CACHE_STORE" value="array"/>
        <env name="DB_CONNECTION" value="sqlite"/>
        <env name="DB_DATABASE" value=":memory:"/>
        <env name="DB_URL" value=""/>
        <env name="MAIL_MAILER" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="PULSE_ENABLED" value="false"/>
        <env name="TELESCOPE_ENABLED" value="false"/>
        <env name="NIGHTWATCH_ENABLED" value="false"/>
    </php>
</phpunit>
'@

Write-ProjectFile 'lang/id/validation.php' @'
<?php

return [

    'accepted' => ':attribute harus diterima.',
    'accepted_if' => ':attribute harus diterima jika :other bernilai :value.',
    'active_url' => ':attribute bukan URL yang valid.',
    'after' => ':attribute harus berupa tanggal setelah :date.',
    'after_or_equal' => ':attribute harus berupa tanggal setelah atau sama dengan :date.',
    'alpha' => ':attribute hanya boleh berisi huruf.',
    'alpha_dash' => ':attribute hanya boleh berisi huruf, angka, strip, dan garis bawah.',
    'alpha_num' => ':attribute hanya boleh berisi huruf dan angka.',
    'any_of' => ':attribute tidak valid.',
    'array' => ':attribute harus berupa array.',
    'ascii' => ':attribute hanya boleh berisi karakter dan simbol alfanumerik satu byte.',
    'before' => ':attribute harus berupa tanggal sebelum :date.',
    'before_or_equal' => ':attribute harus berupa tanggal sebelum atau sama dengan :date.',
    'between' => [
        'array' => ':attribute harus memiliki :min sampai :max item.',
        'file' => ':attribute harus berukuran antara :min sampai :max kilobyte.',
        'numeric' => ':attribute harus bernilai antara :min sampai :max.',
        'string' => ':attribute harus terdiri dari :min sampai :max karakter.',
    ],
    'boolean' => ':attribute harus bernilai benar atau salah.',
    'can' => ':attribute berisi nilai yang tidak diizinkan.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'contains' => ':attribute tidak memuat nilai yang diwajibkan.',
    'current_password' => 'Password salah.',
    'date' => ':attribute bukan tanggal yang valid.',
    'date_equals' => ':attribute harus berupa tanggal yang sama dengan :date.',
    'date_format' => ':attribute tidak sesuai format :format.',
    'decimal' => ':attribute harus memiliki :decimal angka desimal.',
    'declined' => ':attribute harus ditolak.',
    'declined_if' => ':attribute harus ditolak jika :other bernilai :value.',
    'different' => ':attribute dan :other harus berbeda.',
    'digits' => ':attribute harus terdiri dari :digits digit.',
    'digits_between' => ':attribute harus terdiri dari :min sampai :max digit.',
    'dimensions' => 'Dimensi gambar :attribute tidak valid.',
    'distinct' => ':attribute memiliki nilai ganda.',
    'doesnt_contain' => ':attribute tidak boleh memuat salah satu dari: :values.',
    'doesnt_end_with' => ':attribute tidak boleh diakhiri salah satu dari: :values.',
    'doesnt_start_with' => ':attribute tidak boleh diawali salah satu dari: :values.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'encoding' => ':attribute harus berenkode :encoding.',
    'ends_with' => ':attribute harus diakhiri salah satu dari: :values.',
    'enum' => ':attribute yang dipilih tidak valid.',
    'exists' => ':attribute yang dipilih tidak valid.',
    'extensions' => ':attribute harus berekstensi: :values.',
    'file' => ':attribute harus berupa berkas.',
    'filled' => ':attribute wajib diisi.',
    'gt' => [
        'array' => ':attribute harus memiliki lebih dari :value item.',
        'file' => ':attribute harus berukuran lebih dari :value kilobyte.',
        'numeric' => ':attribute harus lebih besar dari :value.',
        'string' => ':attribute harus lebih dari :value karakter.',
    ],
    'gte' => [
        'array' => ':attribute harus memiliki :value item atau lebih.',
        'file' => ':attribute harus berukuran minimal :value kilobyte.',
        'numeric' => ':attribute harus lebih besar atau sama dengan :value.',
        'string' => ':attribute harus minimal :value karakter.',
    ],
    'hex_color' => ':attribute harus berupa warna heksadesimal yang valid.',
    'image' => ':attribute harus berupa gambar.',
    'in' => ':attribute yang dipilih tidak valid.',
    'in_array' => ':attribute tidak ada di dalam :other.',
    'in_array_keys' => ':attribute harus memuat salah satu kunci: :values.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'ip' => ':attribute harus berupa alamat IP yang valid.',
    'ipv4' => ':attribute harus berupa alamat IPv4 yang valid.',
    'ipv6' => ':attribute harus berupa alamat IPv6 yang valid.',
    'json' => ':attribute harus berupa JSON yang valid.',
    'list' => ':attribute harus berupa daftar.',
    'lowercase' => ':attribute harus berhuruf kecil.',
    'lt' => [
        'array' => ':attribute harus memiliki kurang dari :value item.',
        'file' => ':attribute harus berukuran kurang dari :value kilobyte.',
        'numeric' => ':attribute harus lebih kecil dari :value.',
        'string' => ':attribute harus kurang dari :value karakter.',
    ],
    'lte' => [
        'array' => ':attribute tidak boleh memiliki lebih dari :value item.',
        'file' => ':attribute harus berukuran maksimal :value kilobyte.',
        'numeric' => ':attribute harus lebih kecil atau sama dengan :value.',
        'string' => ':attribute harus maksimal :value karakter.',
    ],
    'mac_address' => ':attribute harus berupa alamat MAC yang valid.',
    'max' => [
        'array' => ':attribute tidak boleh memiliki lebih dari :max item.',
        'file' => ':attribute tidak boleh lebih dari :max kilobyte.',
        'numeric' => ':attribute tidak boleh lebih besar dari :max.',
        'string' => ':attribute tidak boleh lebih dari :max karakter.',
    ],
    'max_digits' => ':attribute tidak boleh lebih dari :max digit.',
    'mimes' => ':attribute harus berupa berkas bertipe: :values.',
    'mimetypes' => ':attribute harus berupa berkas bertipe: :values.',
    'min' => [
        'array' => ':attribute harus memiliki minimal :min item.',
        'file' => ':attribute harus berukuran minimal :min kilobyte.',
        'numeric' => ':attribute harus minimal :min.',
        'string' => ':attribute harus minimal :min karakter.',
    ],
    'min_digits' => ':attribute harus minimal :min digit.',
    'missing' => ':attribute harus tidak ada.',
    'missing_if' => ':attribute harus tidak ada jika :other bernilai :value.',
    'missing_unless' => ':attribute harus tidak ada kecuali :other bernilai :value.',
    'missing_with' => ':attribute harus tidak ada jika :values ada.',
    'missing_with_all' => ':attribute harus tidak ada jika :values ada.',
    'multiple_of' => ':attribute harus kelipatan :value.',
    'not_in' => ':attribute yang dipilih tidak valid.',
    'not_regex' => 'Format :attribute tidak valid.',
    'numeric' => ':attribute harus berupa angka.',
    'password' => [
        'letters' => ':attribute harus memuat minimal satu huruf.',
        'mixed' => ':attribute harus memuat minimal satu huruf besar dan satu huruf kecil.',
        'numbers' => ':attribute harus memuat minimal satu angka.',
        'symbols' => ':attribute harus memuat minimal satu simbol.',
        'uncompromised' => ':attribute yang diberikan pernah bocor di internet. Pilih :attribute yang lain.',
    ],
    'present' => ':attribute harus ada.',
    'present_if' => ':attribute harus ada jika :other bernilai :value.',
    'present_unless' => ':attribute harus ada kecuali :other bernilai :value.',
    'present_with' => ':attribute harus ada jika :values ada.',
    'present_with_all' => ':attribute harus ada jika :values ada.',
    'prohibited' => ':attribute tidak boleh diisi.',
    'prohibited_if' => ':attribute tidak boleh diisi jika :other bernilai :value.',
    'prohibited_unless' => ':attribute tidak boleh diisi kecuali :other bernilai :values.',
    'prohibits' => ':attribute melarang :other untuk diisi.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':attribute wajib diisi.',
    'required_array_keys' => ':attribute harus memuat: :values.',
    'required_if' => ':attribute wajib diisi jika :other bernilai :value.',
    'required_if_accepted' => ':attribute wajib diisi jika :other diterima.',
    'required_if_declined' => ':attribute wajib diisi jika :other ditolak.',
    'required_unless' => ':attribute wajib diisi kecuali :other bernilai :values.',
    'required_with' => ':attribute wajib diisi jika :values ada.',
    'required_with_all' => ':attribute wajib diisi jika :values ada.',
    'required_without' => ':attribute wajib diisi jika :values tidak ada.',
    'required_without_all' => ':attribute wajib diisi jika tidak ada satu pun dari :values.',
    'same' => ':attribute dan :other harus sama.',
    'size' => [
        'array' => ':attribute harus memuat :size item.',
        'file' => ':attribute harus berukuran :size kilobyte.',
        'numeric' => ':attribute harus bernilai :size.',
        'string' => ':attribute harus terdiri dari :size karakter.',
    ],
    'starts_with' => ':attribute harus diawali salah satu dari: :values.',
    'string' => ':attribute harus berupa teks.',
    'timezone' => ':attribute harus berupa zona waktu yang valid.',
    'unique' => ':attribute sudah dipakai.',
    'uploaded' => ':attribute gagal diunggah.',
    'uppercase' => ':attribute harus berhuruf besar.',
    'url' => 'Format :attribute tidak valid.',
    'ulid' => ':attribute harus berupa ULID yang valid.',
    'uuid' => ':attribute harus berupa UUID yang valid.',

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    'attributes' => [
        'name' => 'nama',
        'email' => 'email',
        'password' => 'password',
        'password_confirmation' => 'konfirmasi password',
        'current_password' => 'password lama',
        'role' => 'role',
        'code' => 'kode',
        'title' => 'judul',
        'description' => 'deskripsi',
        'instructions' => 'instruksi',
        'deadline_at' => 'batas pengumpulan',
        'start_at' => 'waktu dibuka',
        'end_at' => 'waktu ditutup',
        'duration_minutes' => 'durasi',
        'start_date' => 'tanggal mulai',
        'end_date' => 'tanggal selesai',
        'academic_year_id' => 'tahun ajaran',
        'grade_level' => 'tingkat',
        'class_id' => 'kelas',
        'subject_id' => 'mata pelajaran',
        'teacher_id' => 'guru',
        'teaching_assignment_id' => 'mata pelajaran dan kelas',
        'student_ids' => 'siswa',
        'question_text' => 'teks soal',
        'type' => 'jenis soal',
        'options' => 'pilihan jawaban',
        'correct' => 'jawaban benar',
        'answers' => 'jawaban',
        'essays' => 'jawaban essay',
        'score' => 'nilai',
        'scores' => 'nilai',
        'feedback' => 'catatan',
        'note' => 'catatan',
        'file' => 'berkas',
        'attachment' => 'lampiran',
        'meeting_number' => 'nomor pertemuan',
        'material_type' => 'jenis materi',
        'video_url' => 'tautan video',
        'rows' => 'daftar pengguna',
        'confirm' => 'konfirmasi',
        'target' => 'kelas tujuan',
        'assignment_weight' => 'bobot tugas',
        'quiz_weight' => 'bobot quiz',
        'uts_weight' => 'bobot UTS',
        'uas_weight' => 'bobot UAS',
        'uts' => 'nilai UTS',
        'uas' => 'nilai UAS',
        'is_published' => 'status publikasi',
        'is_active' => 'status aktif',
    ],

];
'@

Write-ProjectFile 'lang/id/auth.php' @'
<?php

return [
    'failed' => 'Email atau password salah.',
    'password' => 'Password yang dimasukkan salah.',
    'throttle' => 'Terlalu banyak percobaan masuk. Coba lagi dalam :seconds detik.',
];
'@

Write-ProjectFile 'lang/id/pagination.php' @'
<?php

return [
    'previous' => '&laquo; Sebelumnya',
    'next' => 'Berikutnya &raquo;',
];
'@

Write-ProjectFile 'lang/id/passwords.php' @'
<?php

return [
    'reset' => 'Password berhasil diatur ulang.',
    'sent' => 'Tautan pengaturan ulang password sudah dikirim.',
    'throttled' => 'Mohon tunggu sebelum mencoba lagi.',
    'token' => 'Token pengaturan ulang password tidak valid.',
    'user' => 'Pengguna dengan email tersebut tidak ditemukan.',
];
'@

# ---------------------------------------------------------------------------
# Tes
# ---------------------------------------------------------------------------

Write-ProjectFile 'tests/Feature/UserImportTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@sekolah.test')->firstOrFail();
    }

    public function test_import_guru_berhasil_dengan_berbagai_pemisah(): void
    {
        $rows = "Pak Andi, andi@sekolah.test\nBu Sari;sari@sekolah.test\nPak Budi\tbudi.guru@sekolah.test\n";

        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'guru'), ['rows' => $rows, 'password' => 'rahasia123'])
            ->assertRedirect(route('admin.users.index', ['role' => 'guru']));

        foreach (['andi@sekolah.test', 'sari@sekolah.test', 'budi.guru@sekolah.test'] as $email) {
            $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'guru', 'is_active' => true]);
        }
    }

    public function test_import_gagal_total_bila_ada_baris_salah(): void
    {
        $rows = "Valid Satu, valid1@sekolah.test\nSalah Format\nBentrok, guru@sekolah.test\n";

        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'guru'), ['rows' => $rows, 'password' => 'rahasia123'])
            ->assertSessionHasErrors('rows');

        $this->assertDatabaseMissing('users', ['email' => 'valid1@sekolah.test']);
    }

    public function test_import_siswa_langsung_ditempatkan_di_kelas(): void
    {
        $class = Classroom::where('name', 'X-1')->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'siswa'), [
                'rows' => "Siswa Baru, baru@sekolah.test\n",
                'class_id' => $class->id,
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('admin.users.index', ['role' => 'siswa']));

        $this->assertDatabaseHas('users', ['email' => 'baru@sekolah.test', 'role' => 'siswa']);
        $this->assertTrue($class->students()->where('email', 'baru@sekolah.test')->exists());
    }

    public function test_email_dobel_dalam_daftar_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.import.store', 'siswa'), [
                'rows' => "A, sama@sekolah.test\nB, sama@sekolah.test\n",
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('rows');

        $this->assertDatabaseMissing('users', ['email' => 'sama@sekolah.test']);
    }

    public function test_halaman_import_dan_tombol_mengikuti_tab(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.import', 'guru'))
            ->assertOk()->assertDontSee('Langsung tempatkan di kelas');

        $this->actingAs($this->admin)->get(route('admin.users.import', 'siswa'))
            ->assertOk()->assertSee('Langsung tempatkan di kelas');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['role' => 'guru']))
            ->assertOk()->assertSee('Import guru')->assertDontSee('Import siswa');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['role' => 'siswa']))
            ->assertOk()->assertSee('Import siswa')->assertDontSee('Import guru');

        $this->actingAs($this->admin)->get(route('admin.users.index'))
            ->assertOk()->assertSee('Import guru')->assertSee('Import siswa');
    }

    public function test_role_selain_guru_siswa_dan_non_admin_ditolak(): void
    {
        $this->actingAs($this->admin)->get('/admin/users/import/admin')->assertNotFound();

        $guru = User::where('email', 'guru@sekolah.test')->firstOrFail();
        $this->actingAs($guru)->get(route('admin.users.import', 'guru'))->assertForbidden();
    }
}
'@

Write-ProjectFile 'tests/Feature/FinalizeExpiredQuizzesTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinalizeExpiredQuizzesTest extends TestCase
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

    public function test_percobaan_kedaluwarsa_ditutup_otomatis_dan_yang_berjalan_dibiarkan(): void
    {
        $quiz = Quiz::firstOrFail();
        $lama = User::where('email', 'siswa@sekolah.test')->firstOrFail();
        $baru = User::where('email', 'budi@sekolah.test')->firstOrFail();

        $expired = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $lama->id, 'started_at' => now()->subHours(3)]);
        $running = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $baru->id, 'started_at' => now()->subMinutes(5)]);

        $this->artisan('quizzes:finalize-expired')->assertSuccessful();

        $expired->refresh();
        $this->assertNotNull($expired->submitted_at);
        $this->assertEquals(0.0, (float) $expired->score);
        $this->assertNull($running->fresh()->submitted_at);
    }

    public function test_menjalankan_command_dua_kali_aman(): void
    {
        $quiz = Quiz::firstOrFail();
        $siswa = User::where('email', 'siswa@sekolah.test')->firstOrFail();
        QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $siswa->id, 'started_at' => now()->subHours(3)]);

        $this->artisan('quizzes:finalize-expired')->assertSuccessful();
        $this->artisan('quizzes:finalize-expired')->assertSuccessful();

        $this->assertSame(1, QuizAttempt::whereNotNull('submitted_at')->count());
        $this->assertSame(0, QuizAttempt::whereNull('submitted_at')->count());
        $this->assertSame(0, QuizAnswer::count());
    }

    public function test_command_terdaftar_di_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('quizzes:finalize-expired')
            ->assertSuccessful();
    }

    public function test_siswa_tidak_bisa_memulai_quiz_periode_arsip(): void
    {
        $quiz = Quiz::firstOrFail();
        $siswa = User::where('email', 'siswa@sekolah.test')->firstOrFail();

        // Semester dimajukan: penugasan semester 1 menjadi arsip.
        \App\Models\AcademicYear::where('is_active', true)->update(['active_semester' => 2]);

        $this->actingAs($siswa)->post(route('student.quizzes.start', $quiz))
            ->assertSessionHasErrors('quiz');

        $this->assertSame(0, QuizAttempt::count());
    }
}
'@

Write-ProjectFile 'tests/Feature/IntegrationSmokeTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ClassMember;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IntegrationSmokeTest extends TestCase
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

    public function test_tamu_diarahkan_ke_login(): void
    {
        foreach (['/', '/materials', '/teacher/materials', '/teacher/assignments', '/student/quizzes'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_halaman_admin_terbuka(): void
    {
        $admin = $this->user('admin@sekolah.test');

        foreach ([
            'admin.dashboard', 'admin.users.index', 'admin.academic-years.index', 'admin.classes.index',
            'admin.subjects.index', 'admin.teaching-assignments.index', 'profile.edit',
        ] as $name) {
            $this->actingAs($admin)->get(route($name))->assertOk();
        }

        foreach (['guru', 'siswa'] as $role) {
            $this->actingAs($admin)->get(route('admin.users.import', $role))->assertOk();
        }
    }

    public function test_halaman_guru_terbuka(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $quiz = Quiz::firstOrFail();
        $task = Assignment::firstOrFail();

        foreach ([
            route('guru.dashboard'), route('guru.classes.index'), route('teacher.materials.index'),
            route('teacher.assignments.index'), route('teacher.assignments.create'),
            route('teacher.assignments.show', $task), route('teacher.assignments.edit', $task),
            route('teacher.quizzes.index'), route('teacher.quizzes.create'), route('teacher.quizzes.edit', $quiz),
            route('teacher.quizzes.results', $quiz), route('teacher.weights.index'), route('teacher.recap.index'),
        ] as $url) {
            $this->actingAs($guru)->get($url)->assertOk();
        }
    }

    public function test_halaman_siswa_terbuka(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $task = Assignment::where('is_published', true)->orderBy('id')->firstOrFail();

        foreach ([
            route('siswa.dashboard'), route('siswa.classes.index'), route('materials.index'),
            route('student.assignments.index'), route('student.assignments.show', $task),
            route('student.quizzes.index'), route('student.grades.index'),
        ] as $url) {
            $this->actingAs($siswa)->get($url)->assertOk();
        }
    }

    public function test_role_tidak_boleh_menyeberang(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($siswa)->get(route('teacher.quizzes.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('teacher.materials.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('teacher.assignments.index'))->assertForbidden();
        $this->actingAs($guru)->get(route('materials.index'))->assertForbidden();
        $this->actingAs($guru)->get(route('student.quizzes.index'))->assertForbidden();
    }

    public function test_siswa_mengerjakan_ujian_dan_nilai_masuk(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $quiz = Quiz::firstOrFail();

        $this->actingAs($siswa)->post(route('student.quizzes.start', $quiz))
            ->assertRedirect(route('student.quizzes.take', $quiz));
        $this->actingAs($siswa)->get(route('student.quizzes.take', $quiz))->assertOk();

        $answers = [];
        foreach ($quiz->questions as $question) {
            $answers[$question->id] = $question->options()->where('is_correct', true)->value('id');
        }

        $this->actingAs($siswa)->post(route('student.quizzes.submit', $quiz), ['answers' => $answers])
            ->assertRedirect(route('student.quizzes.result', $quiz));

        $this->assertEquals(100.0, (float) QuizAttempt::firstOrFail()->score);
        $this->actingAs($siswa)->get(route('student.grades.index'))->assertOk();
    }

    public function test_siswa_mengumpulkan_tugas_lalu_guru_menilai(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $classIds = ClassMember::where('student_id', $siswa->id)->pluck('class_id');
        $taIds = TeachingAssignment::whereIn('class_id', $classIds)->pluck('id');
        $task = Assignment::where('is_published', true)
            ->whereIn('teaching_assignment_id', $taIds)
            ->whereDoesntHave('submissions')
            ->firstOrFail();

        $file = UploadedFile::fake()->create('jawaban.pdf', 100, 'application/pdf');

        $this->actingAs($siswa)->post(route('student.assignments.submit', $task), ['file' => $file, 'note' => 'ok'])
            ->assertRedirect(route('student.assignments.show', $task));

        $this->assertDatabaseHas('submissions', ['assignment_id' => $task->id, 'student_id' => $siswa->id]);

        $submission = Submission::where('assignment_id', $task->id)->firstOrFail();

        $this->actingAs($guru)->put(
            route('teacher.assignments.grade', [$task, $submission]),
            ['score' => 90, 'feedback' => 'Baik']
        )->assertRedirect();

        $this->assertEquals(90.0, (float) $submission->fresh()->score);
        $this->actingAs($guru)->get(route('teacher.recap.index'))->assertOk();
    }
}
'@

# ---------------------------------------------------------------------------
# B2: perbaikan mojibake di semua view (backup dulu, tabel pasangan eksplisit)
# ---------------------------------------------------------------------------

function S([int[]]$codes) { -join ($codes | ForEach-Object { [char]$_ }) }

$mojiPairs = @(
    @{ From = (S 0xE2,0x153,0x201C);  To = (S 0x2713) },   # centang
    @{ From = (S 0xC2,0xB7);          To = (S 0xB7)   },   # titik tengah
    @{ From = (S 0xE2,0x20AC,0x201D); To = (S 0x2014) },   # em dash
    @{ From = (S 0xE2,0x20AC,0x201C); To = (S 0x2013) },   # en dash
    @{ From = (S 0xE2,0x20AC,0x2026); To = (S 0x2026) },   # elipsis
    @{ From = (S 0xE2,0x2020,0x2019); To = (S 0x2192) },   # panah kanan
    @{ From = (S 0xE2,0x20AC,0x2122); To = (S 0x2019) },   # kutip tunggal penutup
    @{ From = (S 0xE2,0x20AC,0x02DC); To = (S 0x2018) },   # kutip tunggal pembuka
    @{ From = (S 0xE2,0x20AC,0x153);  To = (S 0x201C) },   # kutip ganda pembuka
    @{ From = (S 0xE2,0x20AC,0x9D);   To = (S 0x201D) },   # kutip ganda penutup
    @{ From = (S 0xC2,0xA0);          To = ' '        }    # spasi tak terputus
)

Write-Host '--- B2: memeriksa mojibake di resources/views ---' -ForegroundColor Cyan
$fixed = 0
$viewDir = Join-Path $root 'resources/views'
foreach ($f in (Get-ChildItem -Path $viewDir -Recurse -Filter *.php)) {
    $text = [System.IO.File]::ReadAllText($f.FullName, $utf8)
    $new = $text
    foreach ($p in $mojiPairs) { $new = $new.Replace($p.From, $p.To) }
    if ($new -cne $text) {
        $rel = $f.FullName.Substring($root.Length).TrimStart('\', '/')
        Backup-ProjectFile $rel
        [System.IO.File]::WriteAllText($f.FullName, $new, $utf8)
        Write-Host "FIX  $rel"
        $fixed++
    }
}
Write-Host "Mojibake diperbaiki di $fixed file."

$leftover = @()
foreach ($f in (Get-ChildItem -Path $viewDir -Recurse -Filter *.php)) {
    $text = [System.IO.File]::ReadAllText($f.FullName, $utf8)
    if ([regex]::IsMatch($text, '[\u00C2\u00E2]')) { $leftover += $f.FullName.Substring($root.Length).TrimStart('\', '/') }
}
if ($leftover.Count -gt 0) {
    Write-Host 'PERINGATAN: masih ada karakter mencurigakan (U+00C2 / U+00E2) di:' -ForegroundColor Yellow
    $leftover | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
} else {
    Write-Host 'Tidak ada sisa mojibake.' -ForegroundColor Green
}

# ---------------------------------------------------------------------------
# Perintah penutup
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
Write-Host '=== FASE 1a SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'LANGKAH MANUAL (skrip tidak menyentuh .env):' -ForegroundColor Yellow
Write-Host '  1. Buka file .env, ubah/tambahkan:'
Write-Host '       APP_LOCALE=id'
Write-Host '       APP_FALLBACK_LOCALE=id'
Write-Host '       APP_FAKER_LOCALE=id_ID'
Write-Host '  2. Jalankan: php artisan config:clear'
Write-Host '  3. Aktifkan scheduler (lihat panduan di balasan) supaya quiz kedaluwarsa ditutup otomatis.'
Write-Host '  4. Tambahkan _backup_* ke .gitignore bila tidak ingin masuk Git.'