<#
  FASE 5a - P2.1 paksa ganti password, P2.2 pencarian/reset password/NIS-NIP, P2.5 audit log, P2.6 salin penugasan saat kenaikan kelas
  Bergantung pada FASE 1 sampai 4.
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

if (-not (Test-Path 'app/Models/AttendanceCorrection.php')) {
    throw 'app/Models/AttendanceCorrection.php tidak ditemukan. Jalankan FASE 4 dulu.'
}

$root = (Get-Location).Path
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
$backupRoot = Join-Path $root ('_backup_fase5a_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

Write-Host '=== FASE 5a: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# Migration
# ---------------------------------------------------------------------------

Write-ProjectFile 'database/migrations/2026_12_09_500000_add_security_columns_to_users_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Akun yang sudah ada tidak dipaksa ganti password (default false).
            $table->boolean('must_change_password')->default(false)->after('is_active');
            // NIS (siswa) atau NIP (guru), opsional dan unik.
            $table->string('identity_number', 30)->nullable()->unique()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['identity_number']);
            $table->dropColumn(['must_change_password', 'identity_number']);
        });
    }
};
'@

Write-ProjectFile 'database/migrations/2026_12_09_500100_create_audit_logs_table.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index('action');
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
'@

# ---------------------------------------------------------------------------
# Model dan middleware
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Models/AuditLog.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan aktivitas sensitif. Tidak pernah diubah atau dihapus lewat aplikasi. */
class AuditLog extends Model
{
    public const ACTIONS = [
        'semester.close' => 'Tutup semester',
        'promotion.run' => 'Kenaikan kelas',
        'user.toggle' => 'Aktif/nonaktif akun',
        'user.reset_password' => 'Reset password',
        'user.import' => 'Import akun',
        'attendance.correct' => 'Koreksi absensi',
        'warning.revoke' => 'Cabut peringatan',
    ];

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'description', 'meta', 'ip'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    /** Mencatat satu aktivitas. Kegagalan mencatat tidak boleh menggagalkan aksi utama. */
    public static function record(string $action, string $description, ?Model $subject = null, array $meta = []): void
    {
        try {
            self::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'subject_type' => $subject ? $subject::class : null,
                'subject_id' => $subject?->getKey(),
                'description' => $description,
                'meta' => $meta ?: null,
                'ip' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
'@

Write-ProjectFile 'app/Models/User.php' @'
<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'identity_number', 'password', 'role', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    public function classrooms(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'class_members', 'student_id', 'class_id')
            ->withTimestamps();
    }

    public function teachingAssignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'teacher_id');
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

    protected static function booted(): void
    {
        // Setiap koreksi otomatis masuk Log Aktivitas.
        static::created(function (self $c) {
            $c->loadMissing('student:id,name');

            AuditLog::record(
                'attendance.correct',
                'Koreksi absensi ' . ($c->student?->name ?? ('siswa #' . $c->student_id))
                    . ': ' . ($c->old_status ?? 'belum tercatat') . ' menjadi ' . $c->new_status
                    . '. Penyetuju: ' . $c->approved_by_name . ' (' . $c->approval_reference . ').',
                $c,
                ['student_id' => $c->student_id, 'record_id' => $c->attendance_record_id, 'old' => $c->old_status, 'new' => $c->new_status]
            );
        });
    }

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

    protected static function booted(): void
    {
        // Pencabutan otomatis masuk Log Aktivitas.
        static::updated(function (self $w) {
            if ($w->wasChanged('revoked_at') && $w->revoked_at !== null) {
                $w->loadMissing('student:id,name');

                AuditLog::record(
                    'warning.revoke',
                    'Mencabut peringatan ' . strtolower($w->category_label) . ' (tingkat ' . $w->level . ') untuk '
                        . ($w->student?->name ?? ('siswa #' . $w->student_id)) . '. Alasan: ' . $w->revoke_reason,
                    $w,
                    ['student_id' => $w->student_id, 'level' => $w->level, 'category' => $w->category]
                );
            }
        });
    }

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

Write-ProjectFile 'app/Http/Middleware/EnsurePasswordChanged.php' @'
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pengguna yang wajib ganti password hanya boleh membuka halaman ganti password dan logout. */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password
            && ! $request->routeIs('password.force', 'password.force.update', 'logout')) {
            return redirect()->route('password.force');
        }

        return $next($request);
    }
}
'@

Write-ProjectFile 'bootstrap/app.php' @'
<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        // Paksa ganti password untuk akun yang ditandai must_change_password.
        $middleware->web(append: [
            EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
'@

# ---------------------------------------------------------------------------
# Ganti password wajib
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/PasswordController.php' @'
<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman ganti password wajib (login pertama atau setelah di-reset admin). */
class PasswordController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->must_change_password) {
            return redirect()->route($user->role . '.dashboard');
        }

        return view('auth.force-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
            'current_password.current_password' => 'Password lama salah.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'password.different' => 'Password baru harus berbeda dari password lama.',
        ]);

        $user->update(['password' => $data['password'], 'must_change_password' => false]);

        return redirect()->route($user->role . '.dashboard')->with('success', 'Password berhasil diganti.');
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/ProfileController.php' @'
<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai.',
        ]);

        $user->update($data);

        return redirect()->route('profile.edit')->with('success', 'Profil berhasil diperbarui.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
            'current_password.current_password' => 'Password lama salah.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $request->user()->update(['password' => $data['password'], 'must_change_password' => false]);

        return redirect()->route('profile.edit')->with('success', 'Password berhasil diganti.');
    }
}
'@

Write-ProjectFile 'resources/views/auth/force-password.blade.php' @'
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ganti Password | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <div class="flex min-h-screen items-center justify-center p-6">
        <div class="w-full max-w-sm">
            <h1 class="text-2xl font-extrabold tracking-tight">Ganti password</h1>
            <p class="mb-6 mt-1 text-sm text-muted">Demi keamanan, ganti password awal dari sekolah sebelum melanjutkan.</p>

            @if ($errors->any())
                <div class="notice notice-error" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('password.force.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label for="current_password" class="label">Password lama</label>
                    <input id="current_password" name="current_password" type="password" required autofocus autocomplete="current-password" class="input">
                </div>
                <div>
                    <label for="password" class="label">Password baru</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" class="input">
                    <p class="hint">Minimal 8 karakter dan berbeda dari password lama.</p>
                </div>
                <div>
                    <label for="password_confirmation" class="label">Konfirmasi password baru</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
                </div>
                <button type="submit" class="btn btn-primary w-full">Simpan Password</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-4">
                @csrf
                <button type="submit" class="btn btn-ghost w-full">Keluar</button>
            </form>
        </div>
    </div>
</body>
</html>
'@

Write-ProjectFile 'routes/keamanan.php' @'
<?php

use App\Http\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/ganti-password', [PasswordController::class, 'show'])->name('password.force');
    Route::put('/ganti-password', [PasswordController::class, 'update'])->name('password.force.update');
});
'@

# ---------------------------------------------------------------------------
# Pengguna: pencarian, reset password, NIS/NIP
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/UserController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLES = ['guru', 'siswa'];

    public function index(Request $request)
    {
        $role = $request->query('role');
        $role = in_array($role, self::ROLES, true) ? $role : null;

        $status = $request->query('status');
        $status = in_array($status, ['aktif', 'nonaktif'], true) ? $status : null;

        $q = trim((string) $request->query('q', ''));

        $users = User::whereIn('role', self::ROLES)
            ->when($role, fn ($w) => $w->where('role', $role))
            ->when($status === 'aktif', fn ($w) => $w->where('is_active', true))
            ->when($status === 'nonaktif', fn ($w) => $w->where('is_active', false))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('name', 'like', '%' . $q . '%')
                ->orWhere('email', 'like', '%' . $q . '%')
                ->orWhere('identity_number', 'like', '%' . $q . '%')))
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'role' => $role,
            'status' => $status,
            'q' => $q,
        ]);
    }

    public function create()
    {
        return view('admin.users.form', ['user' => new User(['role' => 'siswa'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'identity_number' => $data['identity_number'] ?? null,
            'role' => $data['role'],
            'password' => $data['password'],
            'is_active' => true,
            'must_change_password' => true,
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil ditambahkan. Ia wajib mengganti password saat masuk pertama kali.');
    }

    public function edit(User $user)
    {
        $this->ensureManageable($user);

        return view('admin.users.form', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureManageable($user);
        $data = $this->validated($request, $user);

        if ($data['role'] !== $user->role
            && ($user->classrooms()->exists() || $user->teachingAssignments()->exists())) {
            return back()->withInput()
                ->with('error', 'Role tidak bisa diubah karena pengguna ini sudah punya kelas atau penugasan.');
        }

        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            // Password yang diatur admin dianggap sementara.
            $data['must_change_password'] = true;
        }

        $user->update($data);

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil diperbarui.');
    }

    public function toggle(User $user): RedirectResponse
    {
        $this->ensureManageable($user);

        $user->update(['is_active' => ! $user->is_active]);

        AuditLog::record(
            'user.toggle',
            ($user->is_active ? 'Mengaktifkan' : 'Menonaktifkan') . ' akun ' . $user->name . ' (' . $user->email . ', ' . $user->role . ').',
            $user,
            ['is_active' => (bool) $user->is_active]
        );

        return back()->with('success', $user->is_active
            ? 'Akun ' . $user->name . ' diaktifkan.'
            : 'Akun ' . $user->name . ' dinonaktifkan.');
    }

    /** Membuat password acak. Ditampilkan sekali lewat flash, tidak disimpan di Log Aktivitas. */
    public function resetPassword(User $user): RedirectResponse
    {
        $this->ensureManageable($user);

        $plain = Str::password(10, true, true, false, false);

        $user->update(['password' => $plain, 'must_change_password' => true]);

        AuditLog::record(
            'user.reset_password',
            'Mereset password akun ' . $user->name . ' (' . $user->email . ', ' . $user->role . ').',
            $user
        );

        return back()
            ->with('success', 'Password ' . $user->name . ' direset.')
            ->with('reset_password', ['name' => $user->name, 'email' => $user->email, 'password' => $plain]);
    }

    private function ensureManageable(User $user): void
    {
        abort_unless(in_array($user->role, self::ROLES, true), 404);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'identity_number' => ['nullable', 'string', 'max:30', Rule::unique('users', 'identity_number')->ignore($user?->id)],
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai.',
            'identity_number.max' => 'NIS/NIP maksimal 30 karakter.',
            'identity_number.unique' => 'NIS/NIP ini sudah dipakai.',
            'role.required' => 'Role wajib dipilih.',
            'role.in' => 'Role harus guru atau siswa.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Admin/UserImportController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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
        $seenIdentity = [];
        $errors = [];

        foreach (preg_split('/\R/', trim($data['rows'])) as $number => $line) {
            if (trim($line) === '') {
                continue;
            }

            // Mendukung pemisah koma, titik koma, atau tab (salinan langsung dari Excel).
            $parts = array_map('trim', preg_split('/[,;\t]/', $line));
            $identity = $parts[2] ?? '';
            $row = [
                'name' => $parts[0] ?? '',
                'email' => strtolower($parts[1] ?? ''),
                'identity_number' => $identity === '' ? null : $identity,
            ];

            $check = Validator::make($row, [
                'name' => ['required', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'identity_number' => ['nullable', 'max:30', 'unique:users,identity_number'],
            ], [
                'name.required' => 'nama kosong',
                'name.max' => 'nama terlalu panjang',
                'email.required' => 'email kosong',
                'email.email' => 'format email tidak valid',
                'email.max' => 'email terlalu panjang',
                'email.unique' => 'email sudah terpakai',
                'identity_number.max' => 'NIS/NIP terlalu panjang',
                'identity_number.unique' => 'NIS/NIP sudah terpakai',
            ]);

            if ($check->fails()) {
                $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): ' . $check->errors()->first() . '. Format: "Nama, email, NIS/NIP (opsional)".';
                continue;
            }

            if (isset($users[$row['email']])) {
                $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): email dobel di daftar ini.';
                continue;
            }

            if ($row['identity_number'] !== null) {
                if (isset($seenIdentity[$row['identity_number']])) {
                    $errors[] = 'Baris ' . ($number + 1) . ' ("' . trim($line) . '"): NIS/NIP dobel di daftar ini.';
                    continue;
                }
                $seenIdentity[$row['identity_number']] = true;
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
                $ids[] = User::create($user + [
                    'role' => $role,
                    'is_active' => true,
                    'must_change_password' => true,
                    'password' => $data['password'],
                ])->id;
            }

            if ($role === 'siswa' && ! empty($data['class_id'])) {
                Classroom::findOrFail($data['class_id'])->students()->attach($ids);
            }
        });

        AuditLog::record('user.import', 'Mengimpor ' . count($users) . ' akun ' . $role . '.', null, ['role' => $role, 'jumlah' => count($users)]);

        return redirect()->route('admin.users.index', ['role' => $role])
            ->with('success', count($users) . ' ' . $role . ' berhasil diimpor. Semuanya wajib mengganti password saat masuk pertama kali.');
    }

    private function ensureRole(string $role): void
    {
        abort_unless(in_array($role, self::ROLES, true), 404);
    }
}
'@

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
                          placeholder="{{ $role === 'guru' ? 'Pak Andi Wijaya, andi@sekolah.test, 198001012005011001&#10;Bu Bunga Sari, bunga@sekolah.test' : 'Andi Wijaya, andi@sekolah.test, 2026001&#10;Bunga Sari, bunga@sekolah.test' }}">{{ old('rows') }}</textarea>
                <p class="hint">Satu {{ $role }} per baris: nama, email, lalu {{ $role === 'guru' ? 'NIP' : 'NIS' }} (kolom ketiga opsional). Pemisah koma, titik koma, atau tab (kolom dari Excel bisa langsung ditempel). Bila ada baris salah, tidak ada yang disimpan.</p>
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
                    <p class="hint">Setiap {{ $role }} wajib menggantinya saat masuk pertama kali.</p>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Import {{ $role === 'guru' ? 'Guru' : 'Siswa' }}</button>
        </form>
    </div>
@endsection
'@

Write-ProjectFile 'resources/views/admin/users/form.blade.php' @'
@extends('layouts.app')

@section('title', $user->exists ? 'Edit Pengguna' : 'Tambah Pengguna')

@section('content')
    <div class="card max-w-lg">
        <form method="POST"
              action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}"
              class="space-y-4">
            @csrf
            @if ($user->exists)
                @method('PUT')
            @endif

            <div>
                <label for="name" class="label">Nama</label>
                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                       class="input">
                @error('name')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="email" class="label">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                       class="input">
                @error('email')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="identity_number" class="label">NIS / NIP <span class="font-semibold text-muted">(opsional)</span></label>
                <input id="identity_number" name="identity_number" type="text" maxlength="30" value="{{ old('identity_number', $user->identity_number) }}"
                       class="input">
                @error('identity_number')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="role" class="label">Role</label>
                <select id="role" name="role" required
                        class="input">
                    @foreach (['guru' => 'Guru', 'siswa' => 'Siswa'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('role')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="label">
                    Password @if ($user->exists)<span class="text-muted font-semibold">(kosongkan kalau tidak diganti)</span>@endif
                </label>
                <input id="password" name="password" type="password" @if (! $user->exists) required @endif autocomplete="new-password"
                       class="input">
                <p class="hint">Password yang diatur admin bersifat sementara: pengguna wajib menggantinya saat masuk.</p>
                @error('password')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="label">Konfirmasi password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password"
                       class="input">
            </div>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="btn btn-primary flex-1">Simpan</button>
                <a href="{{ route('admin.users.index') }}"
                   class="btn btn-ghost">Batal</a>
            </div>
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
        $reset = session('reset_password');
    @endphp

    @if ($reset)
        <div class="notice notice-warning" role="alert">
            Password baru untuk <b>{{ $reset['name'] }}</b> ({{ $reset['email'] }}):
            <code class="select-all rounded bg-white px-2 py-0.5 font-mono text-base font-bold">{{ $reset['password'] }}</code>
            <div class="mt-1 font-normal">Catat dan sampaikan sekarang, password ini tidak akan ditampilkan lagi. Pengguna wajib menggantinya saat masuk.</div>
        </div>
    @endif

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

        <form method="GET" action="{{ route('admin.users.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
            @if ($role)
                <input type="hidden" name="role" value="{{ $role }}">
            @endif
            <label class="label !mb-0">Cari
                <input type="text" name="q" value="{{ $q }}" placeholder="Nama, email, atau NIS/NIP" class="input mt-1.5 !w-64">
            </label>
            <label class="label !mb-0">Status
                <select name="status" class="input mt-1.5 !w-32">
                    <option value="">Semua</option>
                    <option value="aktif" @selected($status === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected($status === 'nonaktif')>Nonaktif</option>
                </select>
            </label>
            <button type="submit" class="btn btn-soft">Terapkan</button>
            <a href="{{ route('admin.users.index', $role ? ['role' => $role] : []) }}" class="btn btn-ghost">Reset</a>
        </form>

        @if ($users->isEmpty())
            <p class="empty">Tidak ada pengguna yang cocok.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>NIS/NIP</th>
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
                                <td class="text-muted">{{ $user->identity_number ?: '-' }}</td>
                                <td><span class="badge badge-primary">{{ $user->role }}</span></td>
                                <td>
                                    @if ($user->is_active)
                                        <span class="badge badge-success">Aktif</span>
                                    @else
                                        <span class="badge badge-muted">Nonaktif</span>
                                    @endif
                                    @if ($user->must_change_password)
                                        <span class="badge badge-warning ml-1">Wajib ganti password</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <a href="{{ route('admin.users.edit', $user) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
                                              data-confirm="Reset password {{ $user->name }}? Password lamanya tidak berlaku lagi.">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm">Reset password</button>
                                        </form>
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

# ---------------------------------------------------------------------------
# Log aktivitas
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/AuditLogController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $action = (string) $request->query('action', '');
        $action = array_key_exists($action, AuditLog::ACTIONS) ? $action : null;
        $q = trim((string) $request->query('q', ''));
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        $logs = AuditLog::with('user:id,name,role')
            ->when($action, fn ($w) => $w->where('action', $action))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('description', 'like', '%' . $q . '%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%' . $q . '%'))))
            ->when($from, fn ($w) => $w->whereDate('created_at', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('created_at', '<=', $to))
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'actions' => AuditLog::ACTIONS,
            'filters' => ['action' => $action, 'q' => $q, 'from' => $from, 'to' => $to],
        ]);
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
'@

Write-ProjectFile 'resources/views/admin/audit/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Log Aktivitas')
@section('subtitle', 'Catatan aksi sensitif. Tidak bisa diubah atau dihapus.')

@section('content')
    <div class="card">
        <form method="GET" action="{{ route('admin.audit.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
            <label class="label !mb-0">Aksi
                <select name="action" class="input mt-1.5 !w-48">
                    <option value="">Semua</option>
                    @foreach ($actions as $key => $name)
                        <option value="{{ $key }}" @selected($filters['action'] === $key)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="label !mb-0">Cari
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Pelaku atau isi" class="input mt-1.5 !w-48">
            </label>
            <label class="label !mb-0">Dari
                <input type="date" name="from" value="{{ $filters['from'] }}" class="input mt-1.5 !w-40">
            </label>
            <label class="label !mb-0">Sampai
                <input type="date" name="to" value="{{ $filters['to'] }}" class="input mt-1.5 !w-40">
            </label>
            <button type="submit" class="btn btn-soft">Terapkan</button>
            <a href="{{ route('admin.audit.index') }}" class="btn btn-ghost">Reset</a>
            <span class="badge badge-primary ml-auto">{{ $logs->total() }} catatan</span>
        </form>

        @if ($logs->isEmpty())
            <p class="empty">Belum ada catatan aktivitas.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Keterangan</th><th>IP</th></tr></thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td class="whitespace-nowrap text-muted">{{ $log->created_at->format('d M Y H:i') }}</td>
                                <td class="font-semibold">{{ $log->user?->name ?? 'Sistem' }}</td>
                                <td><span class="badge badge-primary">{{ $log->action_label }}</span></td>
                                <td class="max-w-md">
                                    {{ $log->description }}
                                    @if ($log->meta)
                                        <details class="mt-1 text-[12.5px] text-muted">
                                            <summary class="cursor-pointer font-semibold text-brand">Rincian</summary>
                                            <pre class="mt-1 whitespace-pre-wrap">{{ json_encode($log->meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                                        </details>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-muted">{{ $log->ip ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $logs->links() }}</div>
        @endif
    </div>
@endsection
'@

# ---------------------------------------------------------------------------
# Semester (audit)
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/SemesterController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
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

            AuditLog::record(
                'semester.close',
                "Menutup semester ganjil tahun ajaran {$year->name}; semester genap dimulai dengan {$copied} penugasan.",
                $year,
                ['copied' => $copied]
            );

            return ['success', "Semester ganjil ditutup. Semester genap dimulai dengan {$copied} penugasan. Nilai semester ganjil tetap tersimpan."];
        });

        return redirect()->route('admin.semester.show')->with($result[0], $result[1]);
    }
}
'@

# ---------------------------------------------------------------------------
# Kenaikan kelas (opsi salin penugasan + audit)
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/PromotionController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\GradingWeight;
use App\Models\TeachingAssignment;
use App\Support\GradeCompleteness;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $genap = $year && $year->active_semester === 2;
        $panel = $genap ? GradeCompleteness::panel() : null;

        return view('admin.promotion.show', compact('year', 'classes', 'suggest', 'nextName') + [
            'groups' => $panel['groups'] ?? collect(),
            'summary' => $panel['summary'] ?? ['total' => 0, 'complete' => 0, 'incomplete' => 0, 'ok' => true, 'percent' => 100],
            'last' => $panel['last'] ?? collect(),
            'copyPreview' => $genap ? $this->copyPreview($classes) : ['total' => 0, 'skipped' => 0, 'byClass' => []],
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
            'copy_assignments' => ['nullable', 'boolean'],
            'confirm' => ['accepted'],
        ], [
            'name.unique' => 'Tahun ajaran ini sudah ada.',
            'start_date.after' => 'Tanggal mulai harus setelah tahun ajaran yang sekarang.',
            'end_date.after' => 'Tanggal selesai harus setelah tanggal mulai.',
            'target.*.required' => 'Nama kelas tujuan wajib diisi.',
            'confirm.accepted' => 'Centang konfirmasi dulu.',
        ]);

        $repeat = array_map('intval', $data['repeat'] ?? []);
        $copy = $request->boolean('copy_assignments');

        $result = DB::transaction(function () use ($year, $data, $repeat, $copy) {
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
            $sameName = [];
            foreach ($classes as $class) {
                $sameName[$class->id] = $make($class->name, (int) $class->grade_level);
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

            // Opsional: penugasan guru semester genap disalin ke kelas bernama sama (hanya guru aktif).
            $copied = 0;

            if ($copy) {
                $sources = TeachingAssignment::where('semester', 2)
                    ->whereIn('class_id', $classes->pluck('id'))
                    ->whereHas('teacher', fn ($q) => $q->where('is_active', true))
                    ->with('gradingWeight')
                    ->get();

                foreach ($sources as $source) {
                    $target = $sameName[$source->class_id] ?? null;

                    if (! $target) {
                        continue;
                    }

                    $new = TeachingAssignment::firstOrCreate(
                        ['class_id' => $target->id, 'subject_id' => $source->subject_id, 'semester' => 1],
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
            }

            return ['count' => $count, 'copied' => $copied, 'next' => $next];
        });

        $c = $result['count'];

        AuditLog::record(
            'promotion.run',
            "Kenaikan kelas: tahun ajaran {$year->name} ditutup, {$data['name']} dibuka ({$c['up']} naik, {$c['stay']} mengulang, {$c['graduate']} lulus"
                . ($copy ? ", {$result['copied']} penugasan guru disalin" : '') . ').',
            $result['next'],
            $c + ['copy_assignments' => $copy, 'assignments_copied' => $result['copied']]
        );

        $tail = $copy
            ? " {$result['copied']} penugasan guru disalin, periksa kembali di menu Penugasan Guru."
            : ' Lanjutkan dengan menugaskan guru.';

        return redirect()->route('admin.dashboard')->with(
            'success',
            "Tahun ajaran {$data['name']} dibuka: {$c['up']} siswa naik, {$c['stay']} mengulang, {$c['graduate']} lulus." . $tail
        );
    }

    /** Pratinjau: penugasan semester genap yang akan disalin (hanya guru aktif). */
    private function copyPreview(Collection $classes): array
    {
        if ($classes->isEmpty()) {
            return ['total' => 0, 'skipped' => 0, 'byClass' => []];
        }

        $rows = TeachingAssignment::where('semester', 2)
            ->whereIn('class_id', $classes->pluck('id'))
            ->with('teacher:id,is_active')
            ->get();

        $usable = $rows->filter(fn ($ta) => $ta->teacher && $ta->teacher->is_active);

        return [
            'total' => $usable->count(),
            'skipped' => $rows->count() - $usable->count(),
            'byClass' => $usable->countBy('class_id')->all(),
        ];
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
                                    @if (($copyPreview['byClass'][$class->id] ?? 0) > 0)
                                        <span class="badge badge-muted">{{ $copyPreview['byClass'][$class->id] }} penugasan guru</span>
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
                    <h2 class="card-title mb-1">3. Penugasan guru (opsional)</h2>
                    <p class="mb-3 text-sm text-muted">Struktur kelas yang sama dibuat lagi di tahun ajaran baru dengan nama yang sama. Bila opsi ini dicentang, guru dan mata pelajaran semester genap disalin ke kelas bernama sama (beserta bobot nilainya) sebagai penugasan semester ganjil. Guru nonaktif dilewati.</p>
                    <input type="hidden" name="copy_assignments" value="0">
                    <label class="flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" name="copy_assignments" value="1" class="h-4 w-4 accent-brand" @checked(old('copy_assignments'))>
                        Salin penugasan guru ke tahun ajaran baru
                    </label>
                    <p class="hint">
                        {{ $copyPreview['total'] }} penugasan guru akan disalin{{ $copyPreview['skipped'] > 0 ? ', '.$copyPreview['skipped'].' dilewati karena gurunya nonaktif' : '' }}.
                        Bila dibiarkan kosong, penugasan dibuat manual di menu Penugasan Guru.
                    </p>
                </div>

                <div class="card">
                    <h2 class="card-title mb-3">4. Konfirmasi</h2>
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
# Route, menu
# ---------------------------------------------------------------------------

Write-ProjectFile 'routes/admin.php' @'
<?php

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\AuditLogController;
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

        // Log aktivitas (audit).
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit.index');

        // Import akun: role guru atau siswa. Alamat lama (tanpa role) diarahkan ke siswa.
        Route::redirect('users/import', '/admin/users/import/siswa');
        Route::get('users/import/{role}', [UserImportController::class, 'create'])
            ->whereIn('role', ['guru', 'siswa'])->name('users.import');
        Route::post('users/import/{role}', [UserImportController::class, 'store'])
            ->whereIn('role', ['guru', 'siswa'])->name('users.import.store');

        Route::patch('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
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

// Keamanan akun (ganti password wajib)
require __DIR__.'/keamanan.php';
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
        ['group' => 'Akun', 'label' => 'Log Aktivitas', 'route' => 'admin.audit.index', 'match' => 'admin.audit.*'],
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

- **Admin**: pengguna (import guru dan siswa dari daftar "Nama, email, NIS/NIP", pencarian, reset password), mapel, tahun ajaran, kelas, penempatan siswa, penugasan guru, tutup semester, kenaikan kelas (opsi salin penugasan guru), pemantauan kelengkapan nilai, absensi (rekap, ekspor, koreksi), peringatan siswa, pemberitahuan, log aktivitas.
- **Guru**: materi (berkas atau YouTube), absensi per pertemuan, tugas, quiz (pilihan ganda dan essay), bobot nilai, rekap nilai dengan UTS/UAS, checklist kelengkapan nilai, pemberitahuan.
- **Siswa**: materi, tugas, quiz (sekali kerja, ada timer), nilai per periode, absensi sendiri, peringatan dari admin, pemberitahuan.

## Keamanan akun

- **Ganti password wajib**: akun yang dibuat admin, hasil import, atau hasil reset password ditandai `must_change_password`. Saat masuk, pengguna diarahkan ke halaman Ganti Password dan tidak bisa membuka halaman lain (kecuali Keluar) sampai password diganti. Akun lama tidak dipaksa.
- **Reset password** (menu Pengguna): admin menekan Reset password, sistem membuat password acak yang ditampilkan SEKALI di layar. Sampaikan ke pengguna; password itu tidak disimpan di log.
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

Write-ProjectFile 'tests/Feature/AccountSecurityTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\StudentWarning;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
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

    // P2.1 paksa ganti password

    public function test_akun_wajib_ganti_password_diarahkan_dan_bisa_logout(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['must_change_password' => true]);

        $this->actingAs($siswa)->get(route('siswa.dashboard'))->assertRedirect(route('password.force'));
        $this->actingAs($siswa)->get(route('student.quizzes.index'))->assertRedirect(route('password.force'));
        $this->actingAs($siswa)->get(route('password.force'))->assertOk()->assertSee('Ganti password');

        $this->actingAs($siswa)->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_ganti_password_wajib_validasi_dan_membuka_akses(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['must_change_password' => true]);

        $this->actingAs($siswa)->put(route('password.force.update'), [
            'current_password' => 'salah', 'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($siswa)->put(route('password.force.update'), [
            'current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');

        $this->actingAs($siswa)->put(route('password.force.update'), [
            'current_password' => 'password', 'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('siswa.dashboard'));

        $fresh = $siswa->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('baru12345', $fresh->password));

        $this->actingAs($fresh)->get(route('siswa.dashboard'))->assertOk();
        $this->actingAs($fresh)->get(route('password.force'))->assertRedirect(route('siswa.dashboard'));
    }

    public function test_akun_biasa_tidak_terpengaruh(): void
    {
        $this->actingAs($this->user('guru@sekolah.test'))->get(route('guru.dashboard'))->assertOk();
    }

    public function test_pengguna_buatan_admin_dan_import_wajib_ganti_password(): void
    {
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Guru Baru', 'email' => 'baru@sekolah.test', 'role' => 'guru',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue($this->user('baru@sekolah.test')->must_change_password);

        $this->actingAs($admin)->post(route('admin.users.import.store', 'siswa'), [
            'rows' => "Siswa Impor, impor@sekolah.test\n", 'password' => 'rahasia123',
        ])->assertRedirect();

        $this->assertTrue($this->user('impor@sekolah.test')->must_change_password);
        $this->assertTrue(AuditLog::where('action', 'user.import')->exists());
    }

    // P2.2 pencarian, reset password, NIS/NIP

    public function test_reset_password_menampilkan_sekali_dan_tidak_masuk_log(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');

        $this->actingAs($admin)->post(route('admin.users.reset-password', $siswa))
            ->assertSessionHas('reset_password');

        $plain = session('reset_password')['password'];
        $this->assertSame(10, strlen($plain));

        $fresh = $siswa->fresh();
        $this->assertTrue(Hash::check($plain, $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));
        $this->assertTrue($fresh->must_change_password);

        $log = AuditLog::where('action', 'user.reset_password')->firstOrFail();
        $this->assertSame($admin->id, (int) $log->user_id);
        $this->assertStringNotContainsString($plain, json_encode($log->toArray()));

        $this->actingAs($fresh)->get(route('siswa.dashboard'))->assertRedirect(route('password.force'));
    }

    public function test_hanya_admin_yang_bisa_reset_password_dan_admin_tidak_bisa_direset(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $admin = $this->user('admin@sekolah.test');

        $this->actingAs($guru)->post(route('admin.users.reset-password', $siswa))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.reset-password', $admin))->assertNotFound();
    }

    public function test_pencarian_dan_filter_status_pengguna(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $this->user('budi@sekolah.test')->update(['identity_number' => '2026777']);
        $this->user('citra@sekolah.test')->update(['is_active' => false]);

        $this->actingAs($admin)->get(route('admin.users.index', ['q' => 'budi']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');

        $this->actingAs($admin)->get(route('admin.users.index', ['q' => '2026777']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Dewi Anggraini');

        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'nonaktif']))
            ->assertOk()->assertSee('Citra Lestari')->assertDontSee('Budi Santoso');

        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'aktif']))
            ->assertOk()->assertSee('Budi Santoso')->assertDontSee('Citra Lestari');
    }

    public function test_nis_nip_unik_di_form_dan_import(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $this->user('budi@sekolah.test')->update(['identity_number' => 'NIS-1']);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Ganda', 'email' => 'ganda@sekolah.test', 'role' => 'siswa', 'identity_number' => 'NIS-1',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('identity_number');

        $this->actingAs($admin)->post(route('admin.users.import.store', 'guru'), [
            'rows' => "Pak Satu, satu@sekolah.test, 1980\nBu Dua, dua@sekolah.test; 1980\n", 'password' => 'rahasia123',
        ])->assertSessionHasErrors('rows');
        $this->assertDatabaseMissing('users', ['email' => 'satu@sekolah.test']);

        $this->actingAs($admin)->post(route('admin.users.import.store', 'guru'), [
            'rows' => "Pak Satu, satu@sekolah.test, 1980\nBu Dua, dua@sekolah.test\n", 'password' => 'rahasia123',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'satu@sekolah.test', 'identity_number' => '1980', 'role' => 'guru']);

        $this->actingAs($admin)->post(route('admin.users.import.store', 'guru'), [
            'rows' => "Pak Tiga, tiga@sekolah.test, NIS-1\n", 'password' => 'rahasia123',
        ])->assertSessionHasErrors('rows');
    }

    // P2.5 audit

    public function test_aktif_nonaktif_dan_tutup_semester_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->patch(route('admin.users.toggle', $budi))->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('action', 'user.toggle')->where('subject_id', $budi->id)->exists());

        $this->actingAs($admin)->post(route('admin.semester.close'), ['confirm' => 1])->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('action', 'semester.close')->exists());
    }

    public function test_pencabutan_peringatan_dan_koreksi_absensi_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $guru = $this->user('guru@sekolah.test');
        $siswa = $this->user('siswa@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();

        $warning = StudentWarning::create([
            'student_id' => $siswa->id, 'class_id' => $ta->class_id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'issued_by' => $admin->id, 'category' => 'disiplin', 'level' => 1, 'message' => 'Terlambat.',
        ]);

        $this->actingAs($admin)->patch(route('admin.warnings.revoke', $warning), ['reason' => 'Sudah membaik.'])
            ->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('action', 'warning.revoke')->where('description', 'like', '%Sudah membaik.%')->exists());

        $session = AttendanceSession::create([
            'teaching_assignment_id' => $ta->id, 'meeting_number' => 1, 'meeting_date' => now()->toDateString(),
            'closed_at' => now(), 'closed_by' => $guru->id,
        ]);
        AttendanceRecord::create(['attendance_session_id' => $session->id, 'student_id' => $budi->id, 'status' => 'A', 'recorded_by' => $guru->id]);

        $this->actingAs($admin)->post(route('admin.attendance.correct', $session), [
            'student_id' => $budi->id, 'new_status' => 'S', 'reason' => 'Surat dokter.',
            'approved_by_name' => 'Kepala Sekolah', 'approval_reference' => 'BA/1',
        ])->assertSessionHas('success');

        $this->assertTrue(AuditLog::where('action', 'attendance.correct')->where('description', 'like', '%BA/1%')->exists());
    }

    public function test_halaman_log_aktivitas_dan_filter(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->get(route('admin.audit.index'))->assertOk()->assertSee('Belum ada catatan aktivitas');

        $this->actingAs($admin)->patch(route('admin.users.toggle', $budi));
        $this->actingAs($admin)->post(route('admin.users.reset-password', $budi));

        $this->actingAs($admin)->get(route('admin.audit.index'))
            ->assertOk()->assertSee('Aktif/nonaktif akun')->assertSee('Reset password')->assertSee('Admin Sekolah');

        $this->actingAs($admin)->get(route('admin.audit.index', ['action' => 'user.toggle']))
            ->assertOk()->assertSee('Menonaktifkan')->assertDontSee('Mereset password');

        $this->actingAs($this->user('guru@sekolah.test'))->get(route('admin.audit.index'))->assertForbidden();
    }
}
'@

Write-ProjectFile 'tests/Feature/PromotionCopyTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\ExamScore;
use App\Models\GradingWeight;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PromotionCopyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);

        // Semester genap berjalan dan semua nilai lengkap.
        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);
        TeachingAssignment::query()->update(['semester' => 2]);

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

    private function admin(): User
    {
        return User::where('email', 'admin@sekolah.test')->firstOrFail();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => '2027/2028',
            'start_date' => '2027-07-12',
            'end_date' => '2028-06-24',
            'confirm' => 1,
            'target' => [
                Classroom::where('name', 'X-1')->value('id') => 'XI-1',
                Classroom::where('name', 'XI-1')->value('id') => 'XII-1',
            ],
        ], $extra);
    }

    public function test_pratinjau_jumlah_penugasan_yang_disalin(): void
    {
        $this->actingAs($this->admin())->get(route('admin.promotion.show'))
            ->assertOk()
            ->assertSee('6 penugasan guru akan disalin')
            ->assertSee('Salin penugasan guru ke tahun ajaran baru');
    }

    public function test_tanpa_opsi_penugasan_tidak_disalin_dan_tercatat(): void
    {
        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $this->payload())
            ->assertRedirect(route('admin.dashboard'));

        $next = AcademicYear::where('name', '2027/2028')->firstOrFail();
        $classIds = Classroom::where('academic_year_id', $next->id)->pluck('id');

        $this->assertSame(0, TeachingAssignment::whereIn('class_id', $classIds)->count());

        $log = AuditLog::where('action', 'promotion.run')->firstOrFail();
        $this->assertStringContainsString('2027/2028', $log->description);
    }

    public function test_opsi_salin_penugasan_membuat_penugasan_semester_ganjil(): void
    {
        $guru = User::where('email', 'guru@sekolah.test')->firstOrFail();

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $this->payload(['copy_assignments' => 1]))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success');

        $next = AcademicYear::where('name', '2027/2028')->firstOrFail();
        $classIds = Classroom::where('academic_year_id', $next->id)->pluck('id');
        $copied = TeachingAssignment::whereIn('class_id', $classIds)->get();

        $this->assertSame(6, $copied->count());
        $this->assertSame([1], $copied->pluck('semester')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame([$guru->id], $copied->pluck('teacher_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame(6, GradingWeight::whereIn('teaching_assignment_id', $copied->pluck('id'))->count());

        $this->assertStringContainsString('penugasan guru disalin', AuditLog::where('action', 'promotion.run')->firstOrFail()->description);
    }

    public function test_guru_nonaktif_dilewati_saat_menyalin(): void
    {
        User::where('email', 'guru@sekolah.test')->update(['is_active' => false]);

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $this->payload(['copy_assignments' => 1]))
            ->assertRedirect(route('admin.dashboard'));

        $next = AcademicYear::where('name', '2027/2028')->firstOrFail();
        $classIds = Classroom::where('academic_year_id', $next->id)->pluck('id');

        $this->assertSame(0, TeachingAssignment::whereIn('class_id', $classIds)->count());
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
    Write-Host 'Fase ini menjalankan 2 migration baru (kolom users + tabel audit_logs).' -ForegroundColor Yellow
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
Write-Host '=== FASE 5a SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'CATATAN:' -ForegroundColor Yellow
Write-Host '  - .env tidak disentuh.'
Write-Host '  - Akun yang SUDAH ada tidak dipaksa ganti password. Hanya akun baru, hasil import, dan hasil reset.'
Write-Host '  - Menu baru: Log Aktivitas (admin). Tombol baru: Reset password di menu Pengguna.'
Write-Host '  - FASE 5b: KKM dan predikat, ekspor nilai CSV dan cetak, lupa password lewat admin.'