<#
  FASE 2a - F2 sistem pemberitahuan (tabel notices, lonceng header, halaman Pemberitahuan, menu 3 role)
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
$backupRoot = Join-Path $root ('_backup_fase2a_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

Write-Host '=== FASE 2a: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# Migration
# ---------------------------------------------------------------------------

Write-ProjectFile 'database/migrations/2026_12_09_200000_create_notices_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            // grade_reminder | student_warning | info
            $table->string('type', 30)->default('info');
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
'@

# ---------------------------------------------------------------------------
# Model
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

# ---------------------------------------------------------------------------
# Controller + route
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/NoticeController.php' @'
<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Daftar pemberitahuan milik pengguna yang login (semua role). */
class NoticeController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

        $notices = Notice::where('recipient_id', $userId)
            ->with('sender:id,name')
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('notices.index', [
            'notices' => $notices,
            'filter' => $filter,
            'unread' => Notice::where('recipient_id', $userId)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, Notice $notice): RedirectResponse
    {
        abort_unless((int) $notice->recipient_id === (int) $request->user()->id, 404);

        if ($notice->read_at === null) {
            $notice->update(['read_at' => now()]);
        }

        if ($request->boolean('open') && $notice->safe_link) {
            return redirect($notice->safe_link);
        }

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $count = Notice::where('recipient_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', $count > 0
            ? $count . ' pemberitahuan ditandai sudah dibaca.'
            : 'Tidak ada pemberitahuan yang belum dibaca.');
    }
}
'@

Write-ProjectFile 'routes/pemberitahuan.php' @'
<?php

use App\Http\Controllers\NoticeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('notices')->name('notices.')->group(function () {
    Route::get('/', [NoticeController::class, 'index'])->name('index');
    Route::post('/read-all', [NoticeController::class, 'readAll'])->name('read-all');
    Route::post('/{notice}/read', [NoticeController::class, 'read'])->name('read');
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
'@

# ---------------------------------------------------------------------------
# Menu, provider, layout
# ---------------------------------------------------------------------------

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
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

    'guru' => [
        ['label' => 'Dashboard', 'route' => 'guru.dashboard'],
        ['label' => 'Kelas Saya', 'route' => 'guru.classes.index', 'match' => 'guru.classes.*'],
        ['group' => 'Pembelajaran', 'label' => 'Materi', 'route' => 'teacher.materials.index', 'match' => 'teacher.materials.*'],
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
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

];
'@

Write-ProjectFile 'app/Providers/AppServiceProvider.php' @'
<?php

namespace App\Providers;

use App\Models\Notice;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Jumlah pemberitahuan belum dibaca untuk lonceng dan sidebar: satu query per halaman.
        View::composer('layouts.app', function ($view) {
            $count = 0;
            $user = auth()->user();

            if ($user) {
                try {
                    $count = Notice::where('recipient_id', $user->id)->whereNull('read_at')->count();
                } catch (\Throwable $e) {
                    $count = 0;
                }
            }

            $view->with('unreadNotices', $count);
        });
    }
}
'@

Write-ProjectFile 'resources/views/layouts/app.blade.php' @'
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">

    <div id="sidebar-overlay" class="fixed inset-0 z-30 hidden bg-black/40 lg:hidden" onclick="toggleSidebar()"></div>

    @include('layouts.partials.sidebar')

    <div class="lg:pl-64">
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-[#e6e9f4] bg-white/95 px-5 backdrop-blur lg:px-8">
            <button type="button" onclick="toggleSidebar()" aria-label="Buka menu" class="cursor-pointer rounded-lg border border-[#e6e9f4] p-2 lg:hidden">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="min-w-0">
                <h1 class="truncate text-lg font-bold leading-tight">@yield('title', 'Beranda')</h1>
                @hasSection('subtitle')
                    <p class="truncate text-[13px] text-[#6b7394]">@yield('subtitle')</p>
                @endif
            </div>

            @auth
                <a href="{{ route('notices.index') }}" class="relative ml-auto shrink-0 rounded-lg border border-[#e6e9f4] p-2 hover:bg-canvas"
                   aria-label="Pemberitahuan{{ ($unreadNotices ?? 0) > 0 ? ', '.$unreadNotices.' belum dibaca' : '' }}">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4a2 2 0 01-.6-1.4V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0m6 0H9"/></svg>
                    @if (($unreadNotices ?? 0) > 0)
                        <span class="absolute -right-1.5 -top-1.5 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-[#c92a2f] px-1 text-[10px] font-bold text-white">{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>
                    @endif
                </a>
            @endauth
        </header>

        <main class="mx-auto max-w-[1180px] px-5 pb-16 pt-6 lg:px-8">
            @include('layouts.partials.flash')

            @yield('content')
        </main>
    </div>

    @include('layouts.partials.confirm')

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('-translate-x-full');
            document.getElementById('sidebar-overlay').classList.toggle('hidden');
        }
    </script>
    @stack('scripts')
</body>
</html>
'@

Write-ProjectFile 'resources/views/layouts/partials/sidebar.blade.php' @'
@php
    $user = auth()->user();
    $items = config('menu.' . $user->role, []);

    $icon = fn (string $route) => match (true) {
        str_contains($route, 'dashboard') => 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10',
        str_contains($route, 'notices') => 'M15 17h5l-1.4-1.4a2 2 0 01-.6-1.4V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0m6 0H9',
        str_contains($route, 'promotion') => 'M12 19V5M6 11l6-6 6 6',
        str_contains($route, 'users') => 'M16 20v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1M9.5 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7M21 20v-1a4 4 0 00-3-3.8M16 4.2a3.5 3.5 0 010 6.6',
        str_contains($route, 'teaching') => 'M4 5h16v11H4zM12 16v4M8 20h8',
        str_contains($route, 'academic') || str_contains($route, 'semester') => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        str_contains($route, 'classes') => 'M3 21h18M5 21V5l7-2 7 2v16M9 9h1M14 9h1M9 13h1M14 13h1M10 21v-4h4v4',
        str_contains($route, 'subjects') || str_contains($route, 'materials') => 'M12 6c-2-1.5-5-2-9-1v14c4-1 7-.5 9 1 2-1.5 5-2 9-1V5c-4-1-7-.5-9 1zM12 6v14',
        str_contains($route, 'quizzes') => 'M9 11l3 3 8-8M20 12v7a1 1 0 01-1 1H5a1 1 0 01-1-1V5a1 1 0 011-1h11',
        str_contains($route, 'assignments') => 'M9 4h6v3H9zM9 5H5v16h14V5h-4M9 12h6M9 16h4',
        str_contains($route, 'weights') => 'M4 7h10M18 7h2M4 17h4M12 17h8M16 5v4M10 15v4',
        str_contains($route, 'recap') || str_contains($route, 'grades') => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        default => 'M5 12h14M13 6l6 6-6 6',
    };
@endphp

<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-[#171a33] text-white transition-transform duration-200 lg:translate-x-0">
    <a href="/" class="flex h-16 shrink-0 items-center gap-3 border-b border-white/10 px-5">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-[#4f46e5]">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2 9l10-5 10 5-10 5zM6 11.5V16c3.5 3 8.5 3 12 0v-4.5M22 9v6"/></svg>
        </span>
        <span class="leading-tight">
            <span class="block text-[15px] font-bold">LearnHub</span>
            <span class="block text-[11px] text-white/50">E-Learning SMA</span>
        </span>
    </a>

    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
        @php $lastGroup = null; @endphp
        @foreach ($items as $item)
            @if (($item['group'] ?? null) !== $lastGroup)
                @php $lastGroup = $item['group'] ?? null; @endphp
                <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-white/40">{{ $lastGroup }}</p>
            @endif
            @php
                $exists = Route::has($item['route']);
                $active = $exists && request()->routeIs($item['match'] ?? $item['route']);
            @endphp
            <a @if ($exists) href="{{ route($item['route']) }}" @endif
               @if ($active) aria-current="page" @endif
               class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors {{ $active ? 'bg-[#4f46e5] text-white' : ($exists ? 'text-white/70 hover:bg-white/10 hover:text-white' : 'cursor-not-allowed text-white/30') }}">
                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon($item['route']) }}"/></svg>
                <span class="truncate">{{ $item['label'] }}</span>
                @if ($item['route'] === 'notices.index' && ($unreadNotices ?? 0) > 0)
                    <span class="ml-auto rounded-full bg-[#c92a2f] px-1.5 text-[11px] font-bold text-white">{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="shrink-0 border-t border-white/10 p-3">
        <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-white/10">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-white/10 text-sm font-bold">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
            <span class="min-w-0 leading-tight">
                <span class="block truncate text-sm font-semibold">{{ $user->name }}</span>
                <span class="block text-xs capitalize text-white/50">{{ $user->role }}</span>
            </span>
        </a>
        <form method="POST" action="{{ route('logout') }}" class="mt-2">
            @csrf
            <button type="submit" class="w-full cursor-pointer rounded-lg border border-white/15 px-3 py-2 text-sm font-semibold text-white/80 hover:bg-white/10 hover:text-white">Keluar</button>
        </form>
    </div>
</aside>
'@

# ---------------------------------------------------------------------------
# View halaman Pemberitahuan
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/notices/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Pemberitahuan')
@section('subtitle', 'Pesan dari admin dan sistem untukmu.')

@section('content')
    @php
        $badge = ['grade_reminder' => 'badge-warning', 'student_warning' => 'badge-danger', 'info' => 'badge-primary'];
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

# ---------------------------------------------------------------------------
# Tes
# ---------------------------------------------------------------------------

Write-ProjectFile 'tests/Feature/NoticeTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NoticeTest extends TestCase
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
        $this->get(route('notices.index'))->assertRedirect('/login');
        $this->post(route('notices.read-all'))->assertRedirect('/login');
    }

    public function test_setiap_role_hanya_melihat_pemberitahuannya_sendiri(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($guru, 'info', 'Pesan khusus guru');
        Notice::send($siswa, 'info', 'Pesan khusus siswa');

        $this->actingAs($guru)->get(route('notices.index'))
            ->assertOk()->assertSee('Pesan khusus guru')->assertDontSee('Pesan khusus siswa');

        $this->actingAs($siswa)->get(route('notices.index'))
            ->assertOk()->assertSee('Pesan khusus siswa')->assertDontSee('Pesan khusus guru');

        // Admin juga punya halaman dan menu Pemberitahuan.
        $this->actingAs($admin)->get(route('notices.index'))
            ->assertOk()->assertSee('Belum ada pemberitahuan');
    }

    public function test_menu_pemberitahuan_ada_di_ketiga_role(): void
    {
        foreach (['admin@sekolah.test', 'guru@sekolah.test', 'siswa@sekolah.test'] as $email) {
            $this->actingAs($this->user($email))->get(route('notices.index'))
                ->assertOk()->assertSee('Pemberitahuan');
        }
    }

    public function test_lonceng_menampilkan_jumlah_belum_dibaca(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($siswa, 'info', 'Satu');
        Notice::send($siswa, 'info', 'Dua');
        Notice::send($siswa, 'info', 'Sudah dibaca')->update(['read_at' => now()]);

        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Pemberitahuan, 2 belum dibaca"', false);

        $guru = $this->user('guru@sekolah.test');
        $this->actingAs($guru)->get(route('guru.dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Pemberitahuan"', false);
    }

    public function test_tandai_dibaca_dan_buka_tautan_internal(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $notice = Notice::send($siswa, 'info', 'Ada tugas', null, '/siswa');

        $this->actingAs($siswa)->post(route('notices.read', $notice), ['open' => 1])
            ->assertRedirect('/siswa');

        $this->assertNotNull($notice->fresh()->read_at);
    }

    public function test_tautan_luar_diabaikan(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        foreach (['https://jahat.example.com/x', '//jahat.example.com', 'javascript:alert(1)'] as $link) {
            $notice = Notice::send($siswa, 'info', 'Mencurigakan', null, $link);
            $this->assertNull($notice->safe_link);

            $response = $this->actingAs($siswa)->post(route('notices.read', $notice), ['open' => 1]);
            $response->assertRedirect();
            $this->assertStringNotContainsString('jahat', (string) $response->headers->get('Location'));
            $this->assertNotNull($notice->fresh()->read_at);
        }
    }

    public function test_tidak_bisa_membaca_pemberitahuan_orang_lain(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $milikSiswa = Notice::send($siswa, 'info', 'Rahasia siswa');

        $this->actingAs($guru)->post(route('notices.read', $milikSiswa))->assertNotFound();

        $this->assertNull($milikSiswa->fresh()->read_at);
    }

    public function test_tandai_semua_hanya_mengubah_milik_sendiri(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($siswa, 'info', 'S1');
        Notice::send($siswa, 'info', 'S2');
        Notice::send($siswa, 'info', 'S3');
        Notice::send($guru, 'info', 'G1');

        $this->actingAs($siswa)->post(route('notices.read-all'))->assertSessionHas('success');

        $this->assertSame(0, Notice::where('recipient_id', $siswa->id)->whereNull('read_at')->count());
        $this->assertSame(1, Notice::where('recipient_id', $guru->id)->whereNull('read_at')->count());
    }

    public function test_filter_belum_dibaca(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        Notice::send($siswa, 'info', 'Sudah lewat')->update(['read_at' => now()]);
        Notice::send($siswa, 'info', 'Masih baru');

        $this->actingAs($siswa)->get(route('notices.index', ['filter' => 'unread']))
            ->assertOk()->assertSee('Masih baru')->assertDontSee('Sudah lewat');

        $this->actingAs($siswa)->get(route('notices.index'))
            ->assertOk()->assertSee('Masih baru')->assertSee('Sudah lewat');
    }

    public function test_pengirim_dan_meta_tersimpan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');

        $notice = Notice::send($guru, 'grade_reminder', 'Lengkapi nilai', 'Mohon segera.', '/teacher/recap', $admin->id, ['ta' => [1, 2]]);

        $fresh = $notice->fresh();
        $this->assertSame($admin->id, (int) $fresh->sender_id);
        $this->assertSame(['ta' => [1, 2]], $fresh->meta);
        $this->assertSame('Pengingat nilai', $fresh->type_label);

        $this->actingAs($guru)->get(route('notices.index'))
            ->assertOk()->assertSee('Lengkapi nilai')->assertSee('Admin Sekolah')->assertSee('Pengingat nilai');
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
    Write-Host 'Fase ini menjalankan 1 migration baru (tabel notices).' -ForegroundColor Yellow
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
Write-Host '=== FASE 2a SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'CATATAN:' -ForegroundColor Yellow
Write-Host '  - .env tidak disentuh.'
Write-Host '  - Lonceng di header dan menu Pemberitahuan sekarang ada untuk admin, guru, dan siswa.'
Write-Host '  - FASE 2b akan memakai sistem ini untuk tombol Ingatkan guru.'