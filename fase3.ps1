<#
  FASE 3 - F3 peringatan admin kepada siswa (tabel student_warnings, halaman admin, halaman siswa, notifikasi otomatis)
  Bergantung pada FASE 2a (tabel notices, model Notice).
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

if (-not (Test-Path 'app/Support/GradeCompleteness.php')) {
    throw 'app/Support/GradeCompleteness.php tidak ditemukan. Jalankan FASE 2b dulu.'
}

$root = (Get-Location).Path
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
$backupRoot = Join-Path $root ('_backup_fase3_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

Write-Host '=== FASE 3: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# Migration
# ---------------------------------------------------------------------------

Write-ProjectFile 'database/migrations/2026_12_09_300000_create_student_warnings_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_warnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            // Snapshot kelas dan tahun ajaran saat peringatan dibuat.
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            // akademik | absensi | disiplin | lainnya
            $table->string('category', 20);
            // 1 ringan, 2 sedang, 3 berat
            $table->unsignedTinyInteger('level');
            $table->text('message');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'revoked_at']);
            $table->index(['academic_year_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_warnings');
    }
};
'@

# ---------------------------------------------------------------------------
# Model
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Models/StudentWarning.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peringatan resmi dari admin untuk satu siswa. Tidak dihapus, hanya dicabut. */
class StudentWarning extends Model
{
    public const CATEGORIES = [
        'akademik' => 'Akademik',
        'absensi' => 'Absensi',
        'disiplin' => 'Disiplin',
        'lainnya' => 'Lainnya',
    ];

    public const LEVELS = [1 => 'Ringan', 2 => 'Sedang', 3 => 'Berat'];

    protected $fillable = [
        'student_id', 'class_id', 'academic_year_id', 'issued_by',
        'category', 'level', 'message',
        'acknowledged_at', 'revoked_at', 'revoke_reason',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'acknowledged_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function getIsRevokedAttribute(): bool
    {
        return $this->revoked_at !== null;
    }

    public function getIsAcknowledgedAttribute(): bool
    {
        return $this->acknowledged_at !== null;
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Lainnya';
    }

    public function getLevelLabelAttribute(): string
    {
        return self::LEVELS[$this->level] ?? 'Ringan';
    }

    public function getLevelBadgeAttribute(): string
    {
        return [1 => 'badge-primary', 2 => 'badge-warning', 3 => 'badge-danger'][$this->level] ?? 'badge-muted';
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->is_revoked) {
            return 'Dicabut';
        }

        return $this->is_acknowledged ? 'Sudah dibaca' : 'Belum dibaca';
    }

    public function getStatusBadgeAttribute(): string
    {
        if ($this->is_revoked) {
            return 'badge-muted';
        }

        return $this->is_acknowledged ? 'badge-success' : 'badge-warning';
    }
}
'@

# ---------------------------------------------------------------------------
# Controller admin
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/StudentWarningController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\Notice;
use App\Models\StudentWarning;
use App\Models\User;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin membuat, memantau, dan mencabut peringatan siswa. */
class StudentWarningController extends Controller
{
    public function index(Request $request): View
    {
        $classId = (int) $request->query('class_id');
        $category = $request->string('category')->toString();
        $category = array_key_exists($category, StudentWarning::CATEGORIES) ? $category : null;
        $level = (int) $request->query('level');
        $level = in_array($level, [1, 2, 3], true) ? $level : null;
        $status = $request->string('status')->toString();
        $status = in_array($status, ['aktif', 'dicabut'], true) ? $status : null;
        $q = trim($request->string('q')->toString());

        $warnings = StudentWarning::with(['student:id,name,email', 'classroom:id,name', 'issuer:id,name'])
            ->when($classId > 0, fn ($w) => $w->where('class_id', $classId))
            ->when($category, fn ($w) => $w->where('category', $category))
            ->when($level, fn ($w) => $w->where('level', $level))
            ->when($status === 'aktif', fn ($w) => $w->whereNull('revoked_at'))
            ->when($status === 'dicabut', fn ($w) => $w->whereNotNull('revoked_at'))
            ->when($q !== '', fn ($w) => $w->whereHas('student', fn ($s) => $s
                ->where('name', 'like', '%' . $q . '%')
                ->orWhere('email', 'like', '%' . $q . '%')))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.warnings.index', [
            'warnings' => $warnings,
            'classes' => Classroom::with('academicYear')
                ->orderByDesc('academic_year_id')->orderBy('grade_level')->orderBy('name')->get(),
            'filters' => ['q' => $q, 'class_id' => $classId ?: null, 'category' => $category, 'level' => $level, 'status' => $status],
            'stats' => [
                'active' => StudentWarning::whereNull('revoked_at')->count(),
                'pending' => StudentWarning::whereNull('revoked_at')->whereNull('acknowledged_at')->count(),
                'total' => StudentWarning::count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $year = Period::active();

        $classes = $year
            ? Classroom::where('academic_year_id', $year->id)->orderBy('grade_level')->orderBy('name')->get()
            : collect();

        $classId = (int) $request->query('class_id');

        // Bila hanya siswa yang diberikan (mis. dari panel absensi), kelasnya dicari otomatis.
        if (! $classId && $request->filled('student_id')) {
            $classId = (int) ClassMember::where('student_id', (int) $request->query('student_id'))
                ->whereIn('class_id', $classes->pluck('id'))
                ->value('class_id');
        }

        $class = $classes->firstWhere('id', $classId);

        $students = $class
            ? $class->students()->where('users.is_active', true)->orderBy('name')->get()
            : collect();

        $category = (string) old('category', $request->query('category', 'akademik'));
        $level = (int) old('level', $request->query('level', 1));

        return view('admin.warnings.create', [
            'year' => $year,
            'classes' => $classes,
            'class' => $class,
            'students' => $students,
            'prefill' => [
                'student_id' => (int) old('student_id', $request->query('student_id')),
                'category' => array_key_exists($category, StudentWarning::CATEGORIES) ? $category : 'akademik',
                'level' => in_array($level, [1, 2, 3], true) ? $level : 1,
                'message' => (string) old('message', $request->query('message', '')),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $year = Period::active();

        if (! $year) {
            return back()->with('error', 'Belum ada tahun ajaran aktif.');
        }

        $data = $request->validate([
            'class_id' => ['required', Rule::exists('classes', 'id')->where('academic_year_id', $year->id)],
            'student_id' => ['required', Rule::exists('users', 'id')->where('role', 'siswa')],
            'category' => ['required', Rule::in(array_keys(StudentWarning::CATEGORIES))],
            'level' => ['required', Rule::in([1, 2, 3])],
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'class_id.required' => 'Pilih kelas dulu.',
            'class_id.exists' => 'Kelas harus dari tahun ajaran aktif.',
            'student_id.required' => 'Pilih siswa.',
            'student_id.exists' => 'Siswa yang dipilih tidak valid.',
            'category.required' => 'Kategori wajib dipilih.',
            'category.in' => 'Kategori tidak valid.',
            'level.required' => 'Tingkat peringatan wajib dipilih.',
            'level.in' => 'Tingkat peringatan harus 1, 2, atau 3.',
            'message.required' => 'Isi peringatan wajib diisi.',
            'message.max' => 'Isi peringatan maksimal 2000 karakter.',
        ]);

        $student = User::findOrFail($data['student_id']);

        if (! $student->is_active) {
            return back()->withInput()->with('error', 'Siswa nonaktif tidak bisa diberi peringatan.');
        }

        $member = ClassMember::where('class_id', $data['class_id'])->where('student_id', $student->id)->exists();

        if (! $member) {
            return back()->withInput()->with('error', $student->name . ' bukan anggota kelas yang dipilih.');
        }

        $adminId = (int) $request->user()->id;

        DB::transaction(function () use ($data, $student, $year, $adminId) {
            $warning = StudentWarning::create([
                'student_id' => $student->id,
                'class_id' => (int) $data['class_id'],
                'academic_year_id' => $year->id,
                'issued_by' => $adminId,
                'category' => $data['category'],
                'level' => (int) $data['level'],
                'message' => $data['message'],
            ]);

            Notice::send(
                $student,
                'student_warning',
                'Peringatan ' . strtolower($warning->level_label) . ': ' . $warning->category_label,
                $warning->message . "\n\nBuka halaman Peringatan Saya untuk menandai sudah dibaca.",
                route('student.warnings.index', [], false),
                $adminId,
                ['warning_id' => $warning->id]
            );
        });

        return redirect()->route('admin.warnings.index')
            ->with('success', 'Peringatan untuk ' . $student->name . ' dibuat dan pemberitahuan dikirim.');
    }

    /** Riwayat semua peringatan satu siswa. */
    public function student(User $student): View
    {
        abort_unless($student->role === 'siswa', 404);

        return view('admin.warnings.student', [
            'student' => $student,
            'classes' => $student->classrooms()->with('academicYear')->orderByDesc('academic_year_id')->get(),
            'warnings' => StudentWarning::where('student_id', $student->id)
                ->with(['classroom:id,name', 'issuer:id,name', 'academicYear:id,name'])
                ->latest()->latest('id')->get(),
        ]);
    }

    public function revoke(Request $request, StudentWarning $warning): RedirectResponse
    {
        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Alasan pencabutan wajib diisi.', 'reason.max' => 'Alasan maksimal 500 karakter.']
        );

        if ($warning->is_revoked) {
            return back()->with('error', 'Peringatan ini sudah dicabut sebelumnya.');
        }

        DB::transaction(function () use ($warning, $data, $request) {
            $warning->update(['revoked_at' => now(), 'revoke_reason' => $data['reason']]);

            Notice::send(
                $warning->student_id,
                'info',
                'Peringatan dicabut',
                'Peringatan ' . strtolower($warning->category_label) . ' (' . strtolower($warning->level_label) . ") sudah dicabut.\nAlasan: " . $data['reason'],
                route('student.warnings.index', [], false),
                (int) $request->user()->id,
                ['warning_id' => $warning->id]
            );
        });

        return back()->with('success', 'Peringatan dicabut. Riwayatnya tetap tersimpan.');
    }
}
'@

# ---------------------------------------------------------------------------
# Controller siswa
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Student/WarningController.php' @'
<?php

namespace App\Http\Controllers\Student;

use App\Models\Notice;
use App\Models\StudentWarning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WarningController extends StudentController
{
    public function index(Request $request): View
    {
        $user = $this->student($request);

        return view('student.warnings.index', [
            'warnings' => StudentWarning::where('student_id', $user->id)
                ->with('issuer:id,name')
                ->orderByRaw('CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END')
                ->latest()->latest('id')
                ->get(),
        ]);
    }

    public function acknowledge(Request $request, StudentWarning $warning): RedirectResponse
    {
        $user = $this->student($request);

        abort_unless((int) $warning->student_id === (int) $user->id, 404);

        if ($warning->is_revoked) {
            return back()->with('error', 'Peringatan ini sudah dicabut.');
        }

        if ($warning->is_acknowledged) {
            return back();
        }

        $warning->update(['acknowledged_at' => now()]);

        // Pemberitahuan terkait ikut ditandai sudah dibaca.
        Notice::where('recipient_id', $user->id)
            ->where('type', 'student_warning')
            ->whereNull('read_at')
            ->get()
            ->filter(fn ($notice) => (int) ($notice->meta['warning_id'] ?? 0) === (int) $warning->id)
            ->each(fn ($notice) => $notice->update(['read_at' => now()]));

        return back()->with('success', 'Terima kasih, peringatan ditandai sudah dibaca.');
    }
}
'@

# ---------------------------------------------------------------------------
# Route, menu
# ---------------------------------------------------------------------------

Write-ProjectFile 'routes/peringatan.php' @'
<?php

use App\Http\Controllers\Admin\StudentWarningController;
use App\Http\Controllers\Student\WarningController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin'])->prefix('admin/warnings')->name('admin.warnings.')->group(function () {
    Route::get('/', [StudentWarningController::class, 'index'])->name('index');
    Route::get('/create', [StudentWarningController::class, 'create'])->name('create');
    Route::post('/', [StudentWarningController::class, 'store'])->name('store');
    Route::get('/students/{student}', [StudentWarningController::class, 'student'])->name('student');
    Route::patch('/{warning}/revoke', [StudentWarningController::class, 'revoke'])->name('revoke');
});

Route::middleware(['auth', 'role:siswa'])->prefix('student/warnings')->name('student.warnings.')->group(function () {
    Route::get('/', [WarningController::class, 'index'])->name('index');
    Route::post('/{warning}/acknowledge', [WarningController::class, 'acknowledge'])->name('acknowledge');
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
        ['group' => 'Kesiswaan', 'label' => 'Peringatan Siswa', 'route' => 'admin.warnings.index', 'match' => 'admin.warnings.*'],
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
        ['group' => 'Hasil', 'label' => 'Peringatan Saya', 'route' => 'student.warnings.index', 'match' => 'student.warnings.*'],
        ['group' => 'Akun', 'label' => 'Pemberitahuan', 'route' => 'notices.index', 'match' => 'notices.*'],
    ],

];
'@

# ---------------------------------------------------------------------------
# Dashboard siswa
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

        return view('dashboards.siswa', compact('classroom', 'assignments', 'tasks', 'quizzes', 'subjectNames', 'warnings'));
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
# View siswa
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/student/warnings/_banner.blade.php' @'
{{-- Butuh variabel: $warnings (peringatan aktif milik siswa yang login). --}}
@if ($warnings->isNotEmpty())
    @foreach ($warnings->take(3) as $warning)
        <div class="notice {{ $warning->level === 3 ? 'notice-error' : 'notice-warning' }}" role="alert">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">Peringatan {{ strtolower($warning->level_label) }}: {{ $warning->category_label }}</span>
                        <span class="badge {{ $warning->level_badge }}">Tingkat {{ $warning->level }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line font-normal">{{ $warning->message }}</p>
                    <p class="mt-1 text-[12.5px] font-normal">{{ $warning->created_at->format('d M Y H:i') }}</p>
                </div>
                @if ($warning->is_acknowledged)
                    <span class="badge badge-success">Sudah dibaca</span>
                @else
                    <form method="POST" action="{{ route('student.warnings.acknowledge', $warning) }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm">Saya sudah membaca</button>
                    </form>
                @endif
            </div>
        </div>
    @endforeach

    @if ($warnings->count() > 3)
        <p class="mb-4 text-sm"><a href="{{ route('student.warnings.index') }}" class="font-semibold text-brand hover:underline">Lihat semua peringatan ({{ $warnings->count() }})</a></p>
    @endif
@endif
'@

Write-ProjectFile 'resources/views/student/warnings/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Peringatan Saya')
@section('subtitle', 'Peringatan resmi dari admin sekolah.')

@section('content')
    <div class="card">
        @forelse ($warnings as $warning)
            <div class="list-row items-start {{ $warning->is_revoked ? 'opacity-60' : '' }}">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $warning->category_label }}</span>
                        <span class="badge {{ $warning->level_badge }}">{{ $warning->level_label }} &middot; tingkat {{ $warning->level }}</span>
                        <span class="badge {{ $warning->status_badge }}">{{ $warning->status_label }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line text-sm {{ $warning->is_revoked ? 'line-through' : '' }}">{{ $warning->message }}</p>
                    <p class="mt-1 text-[12.5px] text-muted">
                        {{ $warning->issuer?->name ?? 'Admin' }} &middot; {{ $warning->created_at->format('d M Y H:i') }}
                        @if ($warning->is_acknowledged)
                            &middot; Dibaca {{ $warning->acknowledged_at->format('d M Y H:i') }}
                        @endif
                    </p>
                    @if ($warning->is_revoked)
                        <p class="mt-1 text-[12.5px] text-muted">Dicabut {{ $warning->revoked_at->format('d M Y H:i') }}. Alasan: {{ $warning->revoke_reason }}</p>
                    @endif
                </div>
                @if (! $warning->is_revoked && ! $warning->is_acknowledged)
                    <form method="POST" action="{{ route('student.warnings.acknowledge', $warning) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">Saya sudah membaca</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="empty">Tidak ada peringatan untukmu.</p>
        @endforelse
    </div>
@endsection
'@

# ---------------------------------------------------------------------------
# View admin
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/admin/warnings/_revoke.blade.php' @'
{{-- Butuh variabel: $warning. Form cabut hanya muncul bila peringatan masih aktif. --}}
@unless ($warning->is_revoked)
    <details class="text-sm">
        <summary class="cursor-pointer font-semibold text-[#c92a2f]">Cabut</summary>
        <form method="POST" action="{{ route('admin.warnings.revoke', $warning) }}"
              data-confirm="Cabut peringatan ini? Peringatan tetap tersimpan di riwayat."
              class="mt-2 flex flex-wrap items-center gap-2">
            @csrf
            @method('PATCH')
            <input type="text" name="reason" maxlength="500" required placeholder="Alasan pencabutan" class="input !w-56 !py-1.5">
            <button type="submit" class="btn btn-danger btn-sm">Cabut</button>
        </form>
    </details>
@endunless
'@

Write-ProjectFile 'resources/views/admin/warnings/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Peringatan Siswa')
@section('subtitle', 'Catat dan pantau peringatan resmi untuk siswa.')

@section('content')
    <div class="mb-5 grid gap-4 sm:grid-cols-3">
        <div class="stat"><div class="stat-label">Peringatan aktif</div><div class="stat-value">{{ $stats['active'] }}</div></div>
        <div class="stat"><div class="stat-label">Belum dibaca siswa</div><div class="stat-value">{{ $stats['pending'] }}</div></div>
        <div class="stat"><div class="stat-label">Total riwayat</div><div class="stat-value">{{ $stats['total'] }}</div></div>
    </div>

    <div class="card">
        <div class="card-head">
            <form method="GET" action="{{ route('admin.warnings.index') }}" class="flex flex-1 flex-wrap items-end gap-2">
                <label class="label !mb-0">Siswa
                    <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Nama atau email" class="input mt-1.5 !w-44">
                </label>
                <label class="label !mb-0">Kelas
                    <select name="class_id" class="input mt-1.5 !w-40">
                        <option value="">Semua</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}" @selected($filters['class_id'] == $class->id)>{{ $class->name }} ({{ $class->academicYear->name }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="label !mb-0">Kategori
                    <select name="category" class="input mt-1.5 !w-36">
                        <option value="">Semua</option>
                        @foreach (\App\Models\StudentWarning::CATEGORIES as $key => $name)
                            <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="label !mb-0">Tingkat
                    <select name="level" class="input mt-1.5 !w-32">
                        <option value="">Semua</option>
                        @foreach (\App\Models\StudentWarning::LEVELS as $key => $name)
                            <option value="{{ $key }}" @selected($filters['level'] === $key)>{{ $key }} - {{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="label !mb-0">Status
                    <select name="status" class="input mt-1.5 !w-32">
                        <option value="">Semua</option>
                        <option value="aktif" @selected($filters['status'] === 'aktif')>Aktif</option>
                        <option value="dicabut" @selected($filters['status'] === 'dicabut')>Dicabut</option>
                    </select>
                </label>
                <button type="submit" class="btn btn-soft">Terapkan</button>
                <a href="{{ route('admin.warnings.index') }}" class="btn btn-ghost">Reset</a>
            </form>
            <a href="{{ route('admin.warnings.create') }}" class="btn btn-primary">+ Buat peringatan</a>
        </div>

        @if ($warnings->isEmpty())
            <p class="empty">Belum ada peringatan yang cocok.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Siswa</th><th>Kelas</th><th>Kategori</th><th>Tingkat</th><th>Isi</th><th>Status</th><th>Tanggal</th><th class="text-right">Aksi</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($warnings as $warning)
                            <tr>
                                <td class="font-semibold">
                                    <a href="{{ route('admin.warnings.student', $warning->student_id) }}" class="hover:text-brand">{{ $warning->student->name }}</a>
                                </td>
                                <td class="text-muted">{{ $warning->classroom->name }}</td>
                                <td>{{ $warning->category_label }}</td>
                                <td><span class="badge {{ $warning->level_badge }}">{{ $warning->level }} &middot; {{ $warning->level_label }}</span></td>
                                <td class="max-w-xs text-muted">{{ \Illuminate\Support\Str::limit($warning->message, 80) }}</td>
                                <td><span class="badge {{ $warning->status_badge }}">{{ $warning->status_label }}</span></td>
                                <td class="whitespace-nowrap text-muted">{{ $warning->created_at->format('d M Y') }}</td>
                                <td>
                                    <div class="flex flex-col items-end gap-1">
                                        <a href="{{ route('admin.warnings.student', $warning->student_id) }}" class="btn btn-ghost btn-sm">Riwayat</a>
                                        @include('admin.warnings._revoke', ['warning' => $warning])
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $warnings->links() }}</div>
        @endif
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/admin/warnings/create.blade.php' @'
@extends('layouts.app')

@section('title', 'Buat Peringatan')
@section('subtitle', 'Pilih kelas dulu, lalu siswa. Siswa akan menerima pemberitahuan.')

@section('content')
    <div class="max-w-2xl space-y-5">
        <a href="{{ route('admin.warnings.index') }}" class="btn btn-ghost btn-sm">&larr; Daftar peringatan</a>

        @if (! $year)
            <div class="card"><p class="empty">Belum ada tahun ajaran aktif.</p></div>
        @else
            <form method="GET" action="{{ route('admin.warnings.create') }}" class="card">
                <h2 class="card-title mb-3">1. Pilih kelas ({{ $year->name }})</h2>
                <input type="hidden" name="category" value="{{ $prefill['category'] }}">
                <input type="hidden" name="level" value="{{ $prefill['level'] }}">
                <input type="hidden" name="message" value="{{ $prefill['message'] }}">
                <select name="class_id" class="input" onchange="this.form.submit()">
                    <option value="">Pilih kelas</option>
                    @foreach ($classes as $item)
                        <option value="{{ $item->id }}" @selected($class && $class->id === $item->id)>{{ $item->name }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn btn-soft mt-3">Tampilkan siswa</button></noscript>
            </form>

            @if ($class)
                <form method="POST" action="{{ route('admin.warnings.store') }}" class="card space-y-4">
                    @csrf
                    <input type="hidden" name="class_id" value="{{ $class->id }}">
                    <h2 class="card-title">2. Isi peringatan untuk kelas {{ $class->name }}</h2>

                    <div>
                        <label class="label">Siswa</label>
                        <select name="student_id" class="input" required>
                            <option value="">Pilih siswa</option>
                            @foreach ($students as $student)
                                <option value="{{ $student->id }}" @selected($prefill['student_id'] === (int) $student->id)>{{ $student->name }} ({{ $student->email }})</option>
                            @endforeach
                        </select>
                        @if ($students->isEmpty())
                            <p class="hint">Tidak ada siswa aktif di kelas ini.</p>
                        @endif
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label">Kategori</label>
                            <select name="category" class="input" required>
                                @foreach (\App\Models\StudentWarning::CATEGORIES as $key => $name)
                                    <option value="{{ $key }}" @selected($prefill['category'] === $key)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label">Tingkat</label>
                            <select name="level" class="input" required>
                                @foreach (\App\Models\StudentWarning::LEVELS as $key => $name)
                                    <option value="{{ $key }}" @selected($prefill['level'] === $key)>{{ $key }} - {{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="label">Isi peringatan</label>
                        <textarea name="message" rows="5" maxlength="2000" class="input" required>{{ $prefill['message'] }}</textarea>
                        <p class="hint">Tulis jelas apa masalahnya dan apa yang diharapkan dari siswa. Peringatan tidak bisa dihapus, hanya dicabut dengan alasan.</p>
                    </div>

                    <button type="submit" class="btn btn-primary">Kirim Peringatan</button>
                </form>
            @endif
        @endif
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/admin/warnings/student.blade.php' @'
@extends('layouts.app')

@section('title', 'Riwayat Peringatan')
@section('subtitle', $student->name.' | '.$student->email)

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('admin.warnings.index') }}" class="btn btn-ghost btn-sm">&larr; Daftar peringatan</a>
        <a href="{{ route('admin.warnings.create', ['student_id' => $student->id]) }}" class="btn btn-primary btn-sm">+ Peringatan baru</a>
    </div>

    <div class="card mb-5">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-bold">{{ $student->name }}</span>
            @if ($student->is_active)
                <span class="badge badge-success">Aktif</span>
            @else
                <span class="badge badge-muted">Nonaktif</span>
            @endif
            @foreach ($classes as $class)
                <span class="badge badge-primary">{{ $class->name }} &middot; {{ $class->academicYear->name }}</span>
            @endforeach
        </div>
    </div>

    <div class="card">
        @forelse ($warnings as $warning)
            <div class="list-row items-start {{ $warning->is_revoked ? 'opacity-70' : '' }}">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $warning->category_label }}</span>
                        <span class="badge {{ $warning->level_badge }}">{{ $warning->level }} &middot; {{ $warning->level_label }}</span>
                        <span class="badge {{ $warning->status_badge }}">{{ $warning->status_label }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-line text-sm">{{ $warning->message }}</p>
                    <p class="mt-1 text-[12.5px] text-muted">
                        Kelas {{ $warning->classroom->name }} ({{ $warning->academicYear->name }}) &middot; oleh {{ $warning->issuer?->name ?? '-' }} &middot; {{ $warning->created_at->format('d M Y H:i') }}
                        @if ($warning->is_acknowledged)
                            &middot; dibaca siswa {{ $warning->acknowledged_at->format('d M Y H:i') }}
                        @endif
                    </p>
                    @if ($warning->is_revoked)
                        <p class="mt-1 text-[12.5px] text-muted">Dicabut {{ $warning->revoked_at->format('d M Y H:i') }}. Alasan: {{ $warning->revoke_reason }}</p>
                    @endif
                </div>
                <div>
                    @include('admin.warnings._revoke', ['warning' => $warning])
                </div>
            </div>
        @empty
            <p class="empty">Siswa ini belum pernah diberi peringatan.</p>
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

- **Admin**: pengguna (import guru dan siswa dari daftar "Nama, email"), mapel, tahun ajaran, kelas, penempatan siswa, penugasan guru, tutup semester, kenaikan kelas, pemantauan kelengkapan nilai, peringatan siswa, pemberitahuan.
- **Guru**: materi (berkas atau YouTube), tugas, quiz (pilihan ganda dan essay), bobot nilai, rekap nilai dengan UTS/UAS, checklist kelengkapan nilai, pemberitahuan.
- **Siswa**: materi, tugas, quiz (sekali kerja, ada timer), nilai per periode, peringatan dari admin, pemberitahuan.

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

Write-ProjectFile 'tests/Feature/StudentWarningTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Notice;
use App\Models\StudentWarning;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentWarningTest extends TestCase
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

    private function kelas(string $name = 'X-1'): Classroom
    {
        return Classroom::where('name', $name)->firstOrFail();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'class_id' => $this->kelas()->id,
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'category' => 'akademik',
            'level' => 2,
            'message' => 'Nilai menurun di tiga mapel.',
        ], $override);
    }

    private function buat(array $override = []): StudentWarning
    {
        return StudentWarning::create(array_merge([
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'class_id' => $this->kelas()->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'issued_by' => $this->user('admin@sekolah.test')->id,
            'category' => 'disiplin',
            'level' => 1,
            'message' => 'Sering terlambat masuk kelas.',
        ], $override));
    }

    public function test_admin_membuat_peringatan_dan_pemberitahuan_terkirim(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload())
            ->assertRedirect(route('admin.warnings.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('student_warnings', [
            'student_id' => $siswa->id,
            'class_id' => $this->kelas()->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'issued_by' => $admin->id,
            'category' => 'akademik',
            'level' => 2,
        ]);

        $notice = Notice::where('recipient_id', $siswa->id)->where('type', 'student_warning')->firstOrFail();
        $this->assertSame($admin->id, (int) $notice->sender_id);
        $this->assertSame('/student/warnings', $notice->safe_link);
        $this->assertStringContainsString('Nilai menurun', $notice->body);
    }

    public function test_validasi_dan_siswa_di_luar_kelas_ditolak(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['message' => '']))
            ->assertSessionHasErrors('message');
        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['level' => 9]))
            ->assertSessionHasErrors('level');
        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['category' => 'ngawur']))
            ->assertSessionHasErrors('category');

        // Siswa contoh ada di X-1, bukan di XI-1.
        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload(['class_id' => $this->kelas('XI-1')->id]))
            ->assertSessionHas('error');

        $this->assertSame(0, StudentWarning::count());
    }

    public function test_siswa_nonaktif_tidak_bisa_diberi_peringatan(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['is_active' => false]);

        $this->actingAs($this->user('admin@sekolah.test'))
            ->post(route('admin.warnings.store'), $this->payload())
            ->assertSessionHas('error');

        $this->assertSame(0, StudentWarning::count());
    }

    public function test_hanya_admin_yang_boleh_mengelola(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $warning = $this->buat();

        $this->actingAs($guru)->get(route('admin.warnings.index'))->assertForbidden();
        $this->actingAs($guru)->post(route('admin.warnings.store'), $this->payload())->assertForbidden();
        $this->actingAs($siswa)->get(route('admin.warnings.create'))->assertForbidden();
        $this->actingAs($siswa)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($guru)->get(route('student.warnings.index'))->assertForbidden();

        $this->app['auth']->forgetGuards(); $this->get(route('admin.warnings.index'))->assertRedirect('/login');
    }

    public function test_siswa_melihat_di_dashboard_dan_mengonfirmasi(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->post(route('admin.warnings.store'), $this->payload());
        $warning = StudentWarning::firstOrFail();

        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()->assertSee('Nilai menurun di tiga mapel.')->assertSee('Saya sudah membaca');

        $this->actingAs($siswa)->get(route('student.warnings.index'))
            ->assertOk()->assertSee('Nilai menurun di tiga mapel.');

        // Siswa lain tidak bisa mengonfirmasi peringatan orang lain.
        $this->actingAs($budi)->post(route('student.warnings.acknowledge', $warning))->assertNotFound();
        $this->assertNull($warning->fresh()->acknowledged_at);

        $this->actingAs($siswa)->post(route('student.warnings.acknowledge', $warning))
            ->assertSessionHas('success');

        $this->assertNotNull($warning->fresh()->acknowledged_at);
        $this->assertSame(0, Notice::where('recipient_id', $siswa->id)->where('type', 'student_warning')->whereNull('read_at')->count());

        $this->actingAs($budi)->get(route('siswa.dashboard'))
            ->assertOk()->assertDontSee('Nilai menurun di tiga mapel.');
    }

    public function test_pencabutan_wajib_alasan_dan_riwayat_tetap_ada(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $warning = $this->buat();

        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), [])
            ->assertSessionHasErrors('reason');
        $this->assertNull($warning->fresh()->revoked_at);

        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'Sudah membaik.'])
            ->assertSessionHas('success');

        $fresh = $warning->fresh();
        $this->assertNotNull($fresh->revoked_at);
        $this->assertSame('Sudah membaik.', $fresh->revoke_reason);

        // Pencabutan kedua ditolak.
        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'Lagi'])
            ->assertSessionHas('error');

        // Siswa dapat pemberitahuan pencabutan dan dashboard tidak lagi menampilkannya.
        $this->assertTrue(Notice::where('recipient_id', $siswa->id)->where('type', 'info')->where('title', 'Peringatan dicabut')->exists());
        $this->actingAs($siswa)->get(route('siswa.dashboard'))
            ->assertOk()->assertDontSee('Sering terlambat masuk kelas.');
        $this->actingAs($siswa)->post(route('student.warnings.acknowledge', $warning))
            ->assertSessionHas('error');

        // Riwayat admin tetap menampilkannya, dan tidak ada route hapus.
        $this->actingAs($admin)->get(route('admin.warnings.student', $siswa))
            ->assertOk()->assertSee('Sering terlambat masuk kelas.')->assertSee('Dicabut')->assertSee('Sudah membaik.');
        $this->assertFalse(Route::has('admin.warnings.destroy'));
        $this->assertSame(1, StudentWarning::count());
    }

    public function test_filter_daftar_peringatan(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->buat(['category' => 'disiplin', 'level' => 1, 'message' => 'Pesan disiplin ringan']);
        $this->buat(['category' => 'akademik', 'level' => 3, 'message' => 'Pesan akademik berat']);

        $this->actingAs($admin)->get(route('admin.warnings.index'))
            ->assertOk()->assertSee('Pesan disiplin ringan')->assertSee('Pesan akademik berat');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['category' => 'disiplin']))
            ->assertOk()->assertSee('Pesan disiplin ringan')->assertDontSee('Pesan akademik berat');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['level' => 3]))
            ->assertOk()->assertSee('Pesan akademik berat')->assertDontSee('Pesan disiplin ringan');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['q' => 'Siswa Contoh', 'class_id' => $this->kelas()->id]))
            ->assertOk()->assertSee('Pesan akademik berat');

        $this->actingAs($admin)->get(route('admin.warnings.index', ['q' => 'tidak-ada-nama-ini']))
            ->assertOk()->assertDontSee('Pesan akademik berat');
    }

    public function test_form_terisi_otomatis_dari_query_string(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($admin)->get(route('admin.warnings.create', [
            'student_id' => $siswa->id,
            'category' => 'absensi',
            'level' => 2,
            'message' => 'Kehadiran di bawah 75 persen.',
        ]))
            ->assertOk()
            ->assertSee('Kehadiran di bawah 75 persen.')
            ->assertSee($siswa->email)
            ->assertSee('Isi peringatan untuk kelas X-1');

        $this->actingAs($admin)->get(route('admin.warnings.create'))
            ->assertOk()->assertDontSee('Isi peringatan untuk kelas');
    }

    public function test_halaman_peringatan_terbuka_untuk_semua_role_terkait(): void
    {
        $this->actingAs($this->user('admin@sekolah.test'))->get(route('admin.warnings.index'))->assertOk();
        $this->actingAs($this->user('siswa@sekolah.test'))->get(route('student.warnings.index'))
            ->assertOk()->assertSee('Tidak ada peringatan untukmu.');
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
    Write-Host 'Fase ini menjalankan 1 migration baru (tabel student_warnings).' -ForegroundColor Yellow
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
Write-Host '=== FASE 3 SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'CATATAN:' -ForegroundColor Yellow
Write-Host '  - .env tidak disentuh.'
Write-Host '  - Menu baru: Peringatan Siswa (admin) dan Peringatan Saya (siswa).'
Write-Host '  - Form pembuatan peringatan sudah menerima prefill (student_id, category, level, message) untuk dipakai panel absensi di FASE 4.'