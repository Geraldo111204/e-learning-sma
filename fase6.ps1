<#
  FASE 6 (FINAL) - Penutupan risiko, hardening, backup otomatis, perbaikan sesi/password
  Bergantung pada FASE 1 sampai 5b.
  Aman dijalankan ulang (idempotent), termasuk bila FASE 6 versi lama sudah pernah dijalankan.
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

if (-not (Test-Path 'app/Http/Controllers/ForgotPasswordController.php')) {
    throw 'ForgotPasswordController.php tidak ditemukan. Jalankan FASE 5b dulu.'
}

$root = (Get-Location).Path
$utf8 = New-Object System.Text.UTF8Encoding($false)   # UTF-8 tanpa BOM
$backupRoot = Join-Path $root ('_backup_fase6_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

Write-Host '=== FASE 6 FINAL: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# Middleware keamanan
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Middleware/SecurityHeaders.php' @'
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Header keamanan dasar untuk semua respons. HSTS hanya dikirim bila permintaan memakai HTTPS. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $defaults = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        if ($request->isSecure() && ! $headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
'@

Write-ProjectFile 'app/Http/Middleware/EnsureAccountActive.php' @'
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Akun yang dinonaktifkan langsung dikeluarkan di halaman mana pun, bukan hanya di rute berperan. */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Akun kamu dinonaktifkan. Hubungi admin.']);
        }

        return $next($request);
    }
}
'@

Write-ProjectFile 'bootstrap/app.php' @'
<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\AuthenticateSession;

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

        // Pengaturan proxy tepercaya (TRUSTED_PROXIES) dibaca di AppServiceProvider, bukan di sini,
        // karena .env belum dimuat pada tahap ini.

        $middleware->web(append: [
            // Sesi lama putus otomatis bila password akun berubah atau direset.
            AuthenticateSession::class,
            // Akun nonaktif dikeluarkan di semua halaman.
            EnsureAccountActive::class,
            // Paksa ganti password untuk akun yang ditandai must_change_password.
            EnsurePasswordChanged::class,
        ]);

        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
'@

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
    | Proxy tepercaya
    |--------------------------------------------------------------------------
    |
    | Alamat IP proxy/load balancer dipisah koma, atau * bila semua dipercaya.
    | Dibaca di AppServiceProvider supaya tetap jalan saat config di-cache.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES'),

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

Write-ProjectFile 'app/Providers/AppServiceProvider.php' @'
<?php

namespace App\Providers;

use App\Models\Notice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        // HTTPS dipaksa hanya bila APP_URL memang https, supaya sekolah tanpa HTTPS tidak rusak.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Di belakang proxy/load balancer: isi TRUSTED_PROXIES di .env.
        $proxies = config('app.trusted_proxies');
        if ($proxies && method_exists(TrustProxies::class, 'at')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', (string) $proxies)));
        }

        // Percobaan login dibatasi per kombinasi email dan IP (5 per menit).
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')) . '|' . $request->ip());
        });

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

# ---------------------------------------------------------------------------
# Ganti password: sesi sendiri tidak boleh ikut terputus
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/PasswordController.php' @'
<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        // Sesi lain putus (hash lama), sesi ini tetap hidup.
        $request->session()->put('password_hash_' . Auth::getDefaultDriver(), $user->getAuthPassword());

        return redirect()->route($user->role . '.dashboard')->with('success', 'Password berhasil diganti.');
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/ProfileController.php' @'
<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        $user = $request->user();
        $user->update(['password' => $data['password'], 'must_change_password' => false]);

        // Sesi lain putus (hash lama), sesi ini tetap hidup.
        $request->session()->put('password_hash_' . Auth::getDefaultDriver(), $user->getAuthPassword());

        return redirect()->route('profile.edit')->with('success', 'Password berhasil diganti.');
    }
}
'@

# ---------------------------------------------------------------------------
# Route
# ---------------------------------------------------------------------------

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
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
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

// Keamanan akun (ganti password wajib, lupa password)
require __DIR__.'/keamanan.php';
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
    Route::put('/ganti-password', [PasswordController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('password.force.update');
});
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

// Backup harian database dan berkas privat (lihat config/backup.php).
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping();
'@

# ---------------------------------------------------------------------------
# Backup otomatis
# ---------------------------------------------------------------------------

Write-ProjectFile 'config/backup.php' @'
<?php

return [

    // Folder tujuan paket backup. Harus di luar folder public.
    'path' => env('BACKUP_PATH', storage_path('backups')),

    // Jumlah paket terbaru yang disimpan; yang lebih lama dihapus otomatis.
    'keep' => (int) env('BACKUP_KEEP', 14),

    // Lokasi mysqldump. Di XAMPP Windows biasanya C:\xampp\mysql\bin\mysqldump.exe
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),

];
'@

Write-ProjectFile 'app/Console/Commands/RunBackup.php' @'
<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use ZipArchive;

class RunBackup extends Command
{
    protected $signature = 'backup:run {--keep= : Jumlah paket terbaru yang disimpan (bawaan dari config/backup.php)}';

    protected $description = 'Buat paket backup (dump database + berkas privat) dalam satu berkas zip, lalu rotasi paket lama';

    /** Nama berkas database di dalam zip. */
    private string $entry = 'database.sql';

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('Ekstensi PHP zip belum aktif. Aktifkan extension=zip di php.ini.');

            return self::FAILURE;
        }

        $dir = (string) config('backup.path');

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error('Folder backup tidak bisa dibuat: ' . $dir);

            return self::FAILURE;
        }

        $stamp = date('Ymd_His');
        $dump = $dir . DIRECTORY_SEPARATOR . 'db_' . $stamp . '.tmp';
        $status = $this->dumpDatabase($dump);

        if ($status === 'fail') {
            @unlink($dump);

            return self::FAILURE;
        }

        $zipPath = $dir . DIRECTORY_SEPARATOR . 'backup_' . $stamp . '.zip';
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($dump);
            $this->error('Berkas zip tidak bisa dibuat: ' . $zipPath);

            return self::FAILURE;
        }

        if ($status === 'ok') {
            $zip->addFile($dump, $this->entry);
        }

        $files = $this->addFiles($zip);

        $zip->addFromString('manifest.txt', implode("\n", [
            'Dibuat: ' . date('Y-m-d H:i:s'),
            'Database: ' . ($status === 'ok' ? $this->entry : 'tidak disertakan'),
            'Jumlah berkas privat: ' . $files,
        ]) . "\n");

        $closed = $zip->close();
        @unlink($dump);

        if (! $closed) {
            $this->error('Gagal menulis berkas zip.');

            return self::FAILURE;
        }

        $removed = $this->rotate($dir);

        $this->info('Backup dibuat: ' . $zipPath . ' (' . $files . ' berkas privat'
            . ($status === 'ok' ? ', database disertakan' : ', database TIDAK disertakan') . ', ' . $removed . ' paket lama dihapus).');

        return self::SUCCESS;
    }

    /** Mengembalikan 'ok', 'skip' (tidak didukung/tidak ada berkas), atau 'fail'. */
    private function dumpDatabase(string $target): string
    {
        $name = (string) config('database.default');
        $c = (array) config('database.connections.' . $name);
        $driver = (string) ($c['driver'] ?? '');

        if ($driver === 'sqlite') {
            $db = (string) ($c['database'] ?? '');

            if ($db === '' || $db === ':memory:' || ! is_file($db)) {
                $this->warn('Database SQLite tidak berupa berkas, dump dilewati.');

                return 'skip';
            }

            $this->entry = 'database.sqlite';

            return @copy($db, $target) ? 'ok' : 'fail';
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->warn('Driver database "' . $driver . '" belum didukung, dump dilewati.');

            return 'skip';
        }

        $this->entry = 'database.sql';

        $process = new Process([
            (string) config('backup.mysqldump', 'mysqldump'),
            '--host=' . ($c['host'] ?? '127.0.0.1'),
            '--port=' . ($c['port'] ?? '3306'),
            '--user=' . ($c['username'] ?? 'root'),
            '--single-transaction',
            '--default-character-set=utf8mb4',
            (string) ($c['database'] ?? ''),
        ], null, ['MYSQL_PWD' => (string) ($c['password'] ?? '')]);
        $process->setTimeout(900);

        $handle = fopen($target, 'wb');

        try {
            $process->run(function ($type, $buffer) use ($handle) {
                if ($type === Process::OUT) {
                    fwrite($handle, $buffer);
                }
            });
        } catch (\Throwable $e) {
            fclose($handle);
            $this->error('mysqldump tidak bisa dijalankan: ' . $e->getMessage() . '. Atur BACKUP_MYSQLDUMP di .env.');

            return 'fail';
        }

        fclose($handle);

        if (! $process->isSuccessful()) {
            $this->error('mysqldump gagal: ' . trim($process->getErrorOutput()));

            return 'fail';
        }

        return 'ok';
    }

    /** Menambahkan seluruh isi disk privat ke zip di bawah folder files/. Mengembalikan jumlah berkas. */
    private function addFiles(ZipArchive $zip): int
    {
        $configured = (string) config('filesystems.disks.local.root');
        $root = $configured !== '' ? realpath($configured) : false;

        if (! $root || ! is_dir($root)) {
            return 0;
        }

        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $zip->addFile($file->getPathname(), 'files/' . $relative);
            $count++;
        }

        return $count;
    }

    /** Menyisakan paket terbaru saja. Mengembalikan jumlah paket yang dihapus. */
    private function rotate(string $dir): int
    {
        $keep = max(1, (int) ($this->option('keep') ?: config('backup.keep', 14)));

        $list = glob($dir . DIRECTORY_SEPARATOR . 'backup_*.zip') ?: [];
        rsort($list);

        $removed = 0;
        foreach (array_slice($list, $keep) as $old) {
            if (@unlink($old)) {
                $removed++;
            }
        }

        return $removed;
    }
}
'@

# ---------------------------------------------------------------------------
# .env.example dan panduan produksi
# ---------------------------------------------------------------------------

Write-ProjectFile '.env.example' @'
APP_NAME=Laravel
# Produksi: APP_ENV=production dan APP_DEBUG=false (lihat docs/PRODUKSI.md)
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
# HANYA bila situs memakai HTTPS (di HTTP biasa, login akan gagal bila diaktifkan):
# SESSION_SECURE_COOKIE=true
# SESSION_SAME_SITE=strict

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

# Absensi
ATTENDANCE_MIN_PERCENT=75
ATTENDANCE_MAX_ALPHA=3

# Backup harian (php artisan backup:run). Contoh XAMPP:
# BACKUP_MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe
BACKUP_KEEP=14
# BACKUP_PATH=

# Di belakang proxy/load balancer: alamat IP dipisah koma, atau * bila semua dipercaya
# TRUSTED_PROXIES=
'@

Write-ProjectFile 'docs/PRODUKSI.md' @'
# Panduan produksi LearnHub SMA

## 1. Pengaturan .env wajib sebelum dipakai sekolah

- `APP_ENV=production` dan `APP_DEBUG=false` (jangan pernah menyalakan debug di produksi).
- `APP_URL` diisi alamat sebenarnya. Bila diawali `https://`, aplikasi otomatis memaksa semua tautan memakai HTTPS. Bila sekolah memakai HTTP biasa (jaringan lokal), isi `http://...` dan fitur ini tidak aktif.
- `SESSION_DRIVER=database` (tabel `sessions` dibuat oleh migration).
- `SESSION_SECURE_COOKIE=true` HANYA bila situs memakai HTTPS. Di HTTP biasa, login akan gagal bila opsi ini aktif.
- `LOG_LEVEL=warning` supaya log tidak membengkak.
- `DB_*` diisi akun database khusus aplikasi (bukan root) dengan password kuat.
- `TRUSTED_PROXIES` diisi IP proxy/load balancer bila ada (atau `*` bila semua dipercaya).
- Opsional: `ATTENDANCE_MIN_PERCENT`, `ATTENDANCE_MAX_ALPHA`, `BACKUP_KEEP`, `BACKUP_MYSQLDUMP`, `BACKUP_PATH`.
- Setelah mengubah .env jalankan: `php artisan config:clear` lalu (opsional) `php artisan config:cache`.
- Pastikan `php artisan migrate --force` sudah dijalankan dan tabel `sessions` ada.

## 2. HTTPS

- Pasang sertifikat (Let's Encrypt atau sertifikat sekolah) di web server dan arahkan HTTP ke HTTPS.
- Setelah HTTPS aktif: ubah `APP_URL` ke `https://...`, aktifkan `SESSION_SECURE_COOKIE=true`, lalu `php artisan config:clear`.
- Aplikasi mengirim header HSTS hanya bila permintaan memakai HTTPS.

## 3. Scheduler (wajib)

Satu entri scheduler menjalankan dua tugas: penutupan quiz kedaluwarsa (tiap menit) dan backup harian (02:00).

- Linux: `* * * * * cd /path/proyek && php artisan schedule:run >> /dev/null 2>&1`
- Windows: Task Scheduler, tiap 1 menit, `php.exe artisan schedule:run`, Start in folder proyek.

## 4. Backup dan pemulihan

- Perintah manual: `php artisan backup:run`. Hasil: `storage/backups/backup_YYYYMMDD_HHMMSS.zip`.
- Isi paket: `database.sql` (atau `database.sqlite`), folder `files/` (materi, lampiran tugas, jawaban siswa), dan `manifest.txt`.
- Paket terbaru yang disimpan diatur `BACKUP_KEEP` (bawaan 14).
- MySQL butuh `mysqldump`. Bila tidak ada di PATH, isi `BACKUP_MYSQLDUMP` dengan path lengkap. Ekstensi PHP `zip` harus aktif.
- Salin paket secara berkala ke tempat lain (disk eksternal atau penyimpanan awan). Backup di server yang sama tidak melindungi dari kerusakan server.
- Pemulihan database: `mysql -u USER -p e_learning_sma < database.sql`. Pemulihan berkas: salin isi folder `files/` ke `storage/app/private/`.
- Uji pemulihan di komputer lain minimal sekali sebelum go-live.

## 5. Web server dan PHP

- Document root harus `public/`. Folder lain tidak boleh bisa diakses dari web.
- Batas unggah: `upload_max_filesize` dan `post_max_size` minimal 12M (aplikasi membatasi 10 MB per berkas). Nginx: `client_max_body_size 12m;`
- Izin tulis hanya untuk `storage/` dan `bootstrap/cache/`.
- Aplikasi mengirim header X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy. CSP belum dipasang karena aplikasi memakai skrip inline.

## 6. Keamanan akun

- Login dibatasi 5 percobaan per menit per kombinasi email dan IP.
- Akun nonaktif langsung keluar di halaman mana pun. Sesi di perangkat lain putus otomatis bila password diganti atau direset; sesi yang dipakai untuk mengganti tetap hidup.
- Password awal dan hasil reset wajib diganti saat masuk pertama.
- Semua aksi sensitif tercatat di menu Log Aktivitas.
'@

# ---------------------------------------------------------------------------
# Perapian kontroler admin
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Admin/ClassStudentController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClassStudentController extends Controller
{
    public function index(Classroom $classroom)
    {
        $classroom->load('academicYear');

        $members = $classroom->students()->orderBy('name')->get();

        $available = User::where('role', 'siswa')
            ->where('is_active', true)
            ->whereDoesntHave('classrooms', function ($q) use ($classroom) {
                $q->where('classes.academic_year_id', $classroom->academic_year_id);
            })
            ->orderBy('name')
            ->get();

        return view('admin.classes.students', compact('classroom', 'members', 'available'));
    }

    public function store(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('users', 'id')->where('role', 'siswa')],
        ], [
            'student_ids.required' => 'Pilih minimal satu siswa.',
            'student_ids.min' => 'Pilih minimal satu siswa.',
            'student_ids.*.exists' => 'Ada siswa yang dipilih tidak valid.',
        ]);

        $ids = array_unique($data['student_ids']);

        $inactive = User::whereIn('id', $ids)->where('is_active', false)->pluck('name');
        if ($inactive->isNotEmpty()) {
            return back()->with('error', 'Siswa nonaktif tidak bisa ditempatkan: ' . $inactive->implode(', ') . '.');
        }

        $alreadyPlaced = User::whereIn('id', $ids)
            ->whereHas('classrooms', function ($q) use ($classroom) {
                $q->where('classes.academic_year_id', $classroom->academic_year_id);
            })
            ->pluck('name');
        if ($alreadyPlaced->isNotEmpty()) {
            return back()->with('error', 'Sudah punya kelas di tahun ajaran ini: ' . $alreadyPlaced->implode(', ') . '.');
        }

        $classroom->students()->attach($ids);

        return back()->with('success', count($ids) . ' siswa berhasil ditempatkan di ' . $classroom->name . '.');
    }

    public function destroy(Classroom $classroom, User $student): RedirectResponse
    {
        $classroom->load('academicYear');

        // Harus benar-benar anggota kelas ini.
        if (! $classroom->students()->where('users.id', $student->id)->exists()) {
            return back()->with('error', $student->name . ' bukan anggota kelas ' . $classroom->name . '.');
        }

        // Keanggotaan kelas arsip adalah riwayat, tidak boleh diubah.
        if (! $classroom->academicYear->is_active) {
            return back()->with('error', 'Kelas ini milik tahun ajaran arsip, anggotanya tidak bisa diubah.');
        }

        $assignmentIds = $classroom->teachingAssignments()->pluck('id');

        $hasHistory = DB::table('submissions as s')->join('assignments as a', 'a.id', '=', 's.assignment_id')
                ->whereIn('a.teaching_assignment_id', $assignmentIds)->where('s.student_id', $student->id)->exists()
            || DB::table('quiz_attempts as qa')->join('quizzes as q', 'q.id', '=', 'qa.quiz_id')
                ->whereIn('q.teaching_assignment_id', $assignmentIds)->where('qa.student_id', $student->id)->exists()
            || DB::table('exam_scores')->whereIn('teaching_assignment_id', $assignmentIds)->where('student_id', $student->id)->exists()
            || DB::table('attendance_records as r')->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
                ->whereIn('s.teaching_assignment_id', $assignmentIds)->where('r.student_id', $student->id)->exists();

        if ($hasHistory) {
            return back()->with('error', $student->name . ' sudah punya tugas, nilai, atau absensi di kelas ini, jadi tidak bisa dikeluarkan supaya riwayatnya tidak hilang.');
        }

        $classroom->students()->detach($student->id);

        return back()->with('success', $student->name . ' dikeluarkan dari ' . $classroom->name . '.');
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Admin/ClassroomController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\StudentWarning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClassroomController extends Controller
{
    public function index()
    {
        $classrooms = Classroom::with('academicYear')
            ->withCount(['members', 'teachingAssignments'])
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        return view('admin.classes.index', compact('classrooms'));
    }

    public function create()
    {
        $classroom = new Classroom([
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
        ]);

        return view('admin.classes.form', [
            'classroom' => $classroom,
            'years' => AcademicYear::orderByDesc('start_date')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Classroom::create($this->validated($request));

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function edit(Classroom $classroom)
    {
        return view('admin.classes.form', [
            'classroom' => $classroom,
            'years' => AcademicYear::orderByDesc('start_date')->get(),
        ]);
    }

    public function update(Request $request, Classroom $classroom): RedirectResponse
    {
        $data = $this->validated($request, $classroom);

        if ((int) $data['academic_year_id'] !== (int) $classroom->academic_year_id
            && ($classroom->members()->exists() || $classroom->teachingAssignments()->exists())) {
            return back()->withInput()->with('error', 'Kelas yang sudah punya siswa atau penugasan tidak bisa dipindah tahun ajaran. Gunakan Kenaikan Kelas.');
        }

        $classroom->update($data);

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil diperbarui.');
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        if ($classroom->members()->exists() || $classroom->teachingAssignments()->exists()) {
            return back()->with('error', 'Kelas masih punya siswa atau penugasan guru, jadi tidak bisa dihapus.');
        }

        // Peringatan siswa menyimpan kelas sebagai riwayat dan tidak boleh kehilangan induknya.
        if (StudentWarning::where('class_id', $classroom->id)->exists()) {
            return back()->with('error', 'Kelas ini tercatat di riwayat peringatan siswa, jadi tidak bisa dihapus.');
        }

        $classroom->delete();

        return redirect()->route('admin.classes.index')
            ->with('success', 'Kelas berhasil dihapus.');
    }

    private function validated(Request $request, ?Classroom $classroom = null): array
    {
        return $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'grade_level' => ['required', Rule::in([10, 11, 12])],
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('classes', 'name')
                    ->where('academic_year_id', $request->input('academic_year_id'))
                    ->ignore($classroom?->id),
            ],
        ], [
            'academic_year_id.required' => 'Tahun ajaran wajib dipilih.',
            'grade_level.required' => 'Tingkat wajib dipilih.',
            'grade_level.in' => 'Tingkat harus X, XI, atau XII.',
            'name.required' => 'Nama kelas wajib diisi.',
            'name.unique' => 'Nama kelas ini sudah ada di tahun ajaran tersebut.',
        ]);
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Admin/TeachingAssignmentController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\ExamScore;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TeachingAssignmentController extends Controller
{
    public function index(Request $request)
    {
        $classId = $request->query('class_id');

        $assignments = TeachingAssignment::effective()->with(['classroom.academicYear', 'subject', 'teacher'])
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->get()
            ->sortBy([
                ['classroom.academic_year_id', 'desc'],
                ['classroom.grade_level', 'asc'],
                ['classroom.name', 'asc'],
                ['subject.name', 'asc'],
            ])
            ->values();

        return view('admin.teaching-assignments.index', [
            'assignments' => $assignments,
            'classes' => $this->classes(),
            'classId' => $classId,
        ]);
    }

    public function create()
    {
        $assignment = new TeachingAssignment();

        $activeYearId = AcademicYear::where('is_active', true)->value('id');
        $assignment->class_id = request()->query('class_id')
            ?: Classroom::where('academic_year_id', $activeYearId)->orderBy('grade_level')->orderBy('name')->value('id');

        return view('admin.teaching-assignments.form', $this->formData($assignment));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        // Penugasan baru selalu masuk ke semester yang sedang berjalan di tahun ajaran kelasnya.
        $data['semester'] = $this->semesterOf((int) $data['class_id']);

        TeachingAssignment::create($data);

        return redirect()->route('admin.teaching-assignments.index')
            ->with('success', 'Penugasan guru berhasil ditambahkan.');
    }

    public function edit(TeachingAssignment $teachingAssignment)
    {
        return view('admin.teaching-assignments.form', $this->formData($teachingAssignment));
    }

    public function update(Request $request, TeachingAssignment $teachingAssignment): RedirectResponse
    {
        $data = $this->validated($request, $teachingAssignment);

        $moved = (int) $data['class_id'] !== (int) $teachingAssignment->class_id
            || (int) $data['subject_id'] !== (int) $teachingAssignment->subject_id;

        if ($moved && $this->hasContent($teachingAssignment)) {
            return back()->withInput()->with('error', 'Penugasan ini sudah punya materi, tugas, quiz, absensi, atau nilai. Kelas dan mapel tidak bisa dipindah, hanya gurunya yang bisa diganti.');
        }

        $teachingAssignment->update($data);

        return redirect()->route('admin.teaching-assignments.index')
            ->with('success', 'Penugasan guru berhasil diperbarui.');
    }

    public function destroy(TeachingAssignment $teachingAssignment): RedirectResponse
    {
        if ($this->hasContent($teachingAssignment)) {
            return back()->with('error', 'Penugasan ini sudah dipakai data lain (materi, tugas, quiz, absensi, atau nilai), jadi tidak bisa dihapus.');
        }

        try {
            $teachingAssignment->delete();
        } catch (QueryException $e) {
            return back()->with('error', 'Penugasan ini sudah dipakai data lain, jadi tidak bisa dihapus.');
        }

        return redirect()->route('admin.teaching-assignments.index')
            ->with('success', 'Penugasan guru berhasil dihapus.');
    }

    private function hasContent(TeachingAssignment $assignment): bool
    {
        return $assignment->materials()->exists()
            || $assignment->tasks()->exists()
            || $assignment->quizzes()->exists()
            || ExamScore::where('teaching_assignment_id', $assignment->id)->exists()
            || AttendanceSession::where('teaching_assignment_id', $assignment->id)->exists();
    }

    private function classes()
    {
        return Classroom::with('academicYear')
            ->orderByDesc('academic_year_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();
    }

    /** Semester yang sedang berjalan pada tahun ajaran milik kelas ini (bawaan 1). */
    private function semesterOf(int $classId): int
    {
        return (int) (Classroom::with('academicYear')->find($classId)?->academicYear?->active_semester ?? 1);
    }

    private function formData(TeachingAssignment $assignment): array
    {
        $teachers = User::where('role', 'guru')
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $assignment->teacher_id))
            ->orderBy('name')
            ->get();

        return [
            'assignment' => $assignment,
            'classes' => $this->classes(),
            'subjects' => Subject::orderBy('name')->get(),
            'teachers' => $teachers,
        ];
    }

    private function validated(Request $request, ?TeachingAssignment $assignment = null): array
    {
        return $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'subject_id' => [
                'required', 'exists:subjects,id',
                Rule::unique('teaching_assignments', 'subject_id')
                    ->where('class_id', $request->input('class_id'))
                    ->where('semester', $assignment?->semester ?? $this->semesterOf((int) $request->input('class_id')))
                    ->ignore($assignment?->id),
            ],
            'teacher_id' => ['required', Rule::exists('users', 'id')->where('role', 'guru')],
        ], [
            'class_id.required' => 'Kelas wajib dipilih.',
            'subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'subject_id.unique' => 'Mata pelajaran ini sudah punya guru di kelas tersebut.',
            'teacher_id.required' => 'Guru wajib dipilih.',
            'teacher_id.exists' => 'Guru yang dipilih tidak valid.',
        ]);
    }
}
'@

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

        $passwordSet = ! empty($data['password']);

        if (! $passwordSet) {
            unset($data['password']);
        } else {
            // Password yang diatur admin dianggap sementara.
            $data['must_change_password'] = true;
        }

        $user->update($data);

        if ($passwordSet) {
            AuditLog::record(
                'user.reset_password',
                'Admin mengatur password baru lewat form edit untuk akun ' . $user->name . ' (' . $user->email . ', ' . $user->role . ').',
                $user
            );
        }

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
use Illuminate\Validation\Rule;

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
            'repeat.*' => ['integer', Rule::exists('users', 'id')->where('role', 'siswa')],
            'copy_assignments' => ['nullable', 'boolean'],
            'confirm' => ['accepted'],
        ], [
            'name.unique' => 'Tahun ajaran ini sudah ada.',
            'start_date.after' => 'Tanggal mulai harus setelah tahun ajaran yang sekarang.',
            'end_date.after' => 'Tanggal selesai harus setelah tanggal mulai.',
            'target.*.required' => 'Nama kelas tujuan wajib diisi.',
            'repeat.*.exists' => 'Ada siswa tinggal kelas yang tidak valid.',
            'confirm.accepted' => 'Centang konfirmasi dulu.',
        ]);

        // Pemeriksaan kelas tujuan: lengkap, dikenal, dan tidak bentrok dengan kelas tingkat lain.
        $currentClasses = $year->classrooms()->get(['id', 'name', 'grade_level']);
        $target = $data['target'] ?? [];
        $errors = [];

        if (array_diff(array_map('intval', array_keys($target)), $currentClasses->pluck('id')->map(fn ($v) => (int) $v)->all())) {
            $errors[] = 'Ada kelas tujuan yang tidak dikenal.';
        }

        $gradeByName = $currentClasses->mapWithKeys(fn ($c) => [(string) $c->name => (int) $c->grade_level]);

        foreach ($currentClasses as $class) {
            if ((int) $class->grade_level >= 12) {
                continue;
            }

            $name = trim((string) ($target[$class->id] ?? ''));

            if ($name === '') {
                $errors[] = 'Kelas tujuan untuk ' . $class->name . ' wajib diisi.';
                continue;
            }

            if ($gradeByName->has($name) && $gradeByName[$name] !== (int) $class->grade_level + 1) {
                $errors[] = 'Kelas tujuan "' . $name . '" untuk ' . $class->name . ' bentrok dengan kelas bernama sama di tingkat lain. Ganti namanya.';
            }
        }

        if ($errors) {
            return back()->withInput()->withErrors(['target' => $errors]);
        }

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
                        $make($data['target'][$class->id], $class->grade_level + 1)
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
                    $targetClass = $sameName[$source->class_id] ?? null;

                    if (! $targetClass) {
                        continue;
                    }

                    $new = TeachingAssignment::firstOrCreate(
                        ['class_id' => $targetClass->id, 'subject_id' => $source->subject_id, 'semester' => 1],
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

# ---------------------------------------------------------------------------
# Tes
# ---------------------------------------------------------------------------

# Sesi tes dipakai bersama antar permintaan. Tanpa pembersihan, hash password pengguna
# sebelumnya ikut terbawa saat tes berganti actingAs dan AuthenticateSession mengeluarkan pengguna.
Write-ProjectFile 'tests/TestCase.php' @'
<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(UserContract $user, $guard = null)
    {
        $this->flushSession();

        return parent::actingAs($user, $guard);
    }
}
'@

Write-ProjectFile 'tests/Feature/HardeningTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\ClassMember;
use App\Models\Classroom;
use App\Models\StudentWarning;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HardeningTest extends TestCase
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

    public function test_header_keamanan_terpasang(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_akun_nonaktif_dikeluarkan_di_halaman_tanpa_role(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['is_active' => false]);

        $this->actingAs($siswa)->get(route('notices.index'))->assertRedirect(route('login'));
        $this->actingAs($siswa)->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_sesi_dengan_password_lama_diputus(): void
    {
        $siswa = $this->user('siswa@sekolah.test');

        // actingAs dulu (membersihkan sesi), baru isi hash lama.
        $this->actingAs($siswa)
            ->withSession(['password_hash_web' => 'hash-lama'])
            ->get(route('siswa.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_ganti_password_wajib_tidak_memutus_sesi_sendiri(): void
    {
        $siswa = $this->user('siswa@sekolah.test');
        $siswa->update(['must_change_password' => true]);

        $this->actingAs($siswa);

        $this->put(route('password.force.update'), [
            'current_password' => 'password',
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('siswa.dashboard'));

        $this->get(route('siswa.dashboard'))->assertOk();
    }

    public function test_login_dibatasi_per_email(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.attempt'), ['email' => 'siswa@sekolah.test', 'password' => 'salah'])
                ->assertStatus(302);
        }

        $this->post(route('login.attempt'), ['email' => 'siswa@sekolah.test', 'password' => 'salah'])
            ->assertStatus(429);
    }

    public function test_admin_mengatur_password_lewat_form_edit_tercatat(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');

        $this->actingAs($admin)->put(route('admin.users.update', $budi), [
            'name' => $budi->name,
            'email' => $budi->email,
            'role' => 'siswa',
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue(AuditLog::where('action', 'user.reset_password')->where('subject_id', $budi->id)->exists());
        $this->assertTrue($budi->fresh()->must_change_password);
    }

    public function test_kelas_dengan_riwayat_peringatan_tidak_bisa_dihapus(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $yearId = AcademicYear::where('is_active', true)->value('id');

        $kelas = Classroom::create(['academic_year_id' => $yearId, 'grade_level' => 10, 'name' => 'X-9']);

        StudentWarning::create([
            'student_id' => $this->user('siswa@sekolah.test')->id,
            'class_id' => $kelas->id,
            'academic_year_id' => $yearId,
            'issued_by' => $admin->id,
            'category' => 'disiplin',
            'level' => 1,
            'message' => 'Uji.',
        ]);

        $this->actingAs($admin)->delete(route('admin.classes.destroy', $kelas))->assertSessionHas('error');
        $this->assertDatabaseHas('classes', ['id' => $kelas->id]);
    }

    public function test_mengeluarkan_siswa_bukan_anggota_ditolak(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();
        $luar = User::create(['name' => 'Siswa Luar', 'email' => 'luar@sekolah.test', 'role' => 'siswa', 'is_active' => true, 'password' => 'rahasia123']);

        $this->actingAs($admin)
            ->delete(route('admin.classes.students.destroy', [$ta->class_id, $luar->id]))
            ->assertSessionHas('error');
    }

    public function test_siswa_dengan_riwayat_absensi_tidak_bisa_dikeluarkan(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();

        $session = AttendanceSession::create([
            'teaching_assignment_id' => $ta->id,
            'meeting_number' => 1,
            'meeting_date' => now()->toDateString(),
        ]);
        AttendanceRecord::create(['attendance_session_id' => $session->id, 'student_id' => $budi->id, 'status' => 'H']);

        $this->actingAs($admin)
            ->delete(route('admin.classes.students.destroy', [$ta->class_id, $budi->id]))
            ->assertSessionHas('error');

        $this->assertTrue(ClassMember::where('class_id', $ta->class_id)->where('student_id', $budi->id)->exists());
    }

    public function test_kelas_arsip_tidak_bisa_diubah_anggotanya(): void
    {
        $admin = $this->user('admin@sekolah.test');
        $budi = $this->user('budi@sekolah.test');
        $ta = TeachingAssignment::orderBy('id')->firstOrFail();

        AcademicYear::where('is_active', true)->update(['is_active' => false]);

        $this->actingAs($admin)
            ->delete(route('admin.classes.students.destroy', [$ta->class_id, $budi->id]))
            ->assertSessionHas('error');

        $this->assertTrue(ClassMember::where('class_id', $ta->class_id)->where('student_id', $budi->id)->exists());
    }

    public function test_backup_membuat_zip_berisi_berkas_privat_dan_merotasi(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('Ekstensi zip tidak aktif.');
        }

        $dir = storage_path('framework/testing/backup_' . uniqid());
        config(['backup.path' => $dir, 'backup.keep' => 2]);
        config(['filesystems.disks.local.root' => Storage::disk('local')->path('')]);

        Storage::disk('local')->put('materials/uji/halo.txt', 'isi');

        mkdir($dir, 0775, true);
        foreach (['20200101_000000', '20200102_000000', '20200103_000000'] as $stamp) {
            file_put_contents($dir . '/backup_' . $stamp . '.zip', 'x');
        }

        $this->artisan('backup:run')->assertSuccessful();

        $zips = glob($dir . '/backup_*.zip');
        $this->assertCount(2, $zips);

        sort($zips);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open(end($zips)) === true);
        $this->assertNotFalse($zip->locateName('files/materials/uji/halo.txt'));
        $this->assertNotFalse($zip->locateName('manifest.txt'));
        $zip->close();

        foreach (glob($dir . '/*') as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }

    public function test_backup_terdaftar_di_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('backup:run')
            ->assertSuccessful();
    }
}
'@

Write-ProjectFile 'tests/Feature/PromotionValidationTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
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

class PromotionValidationTest extends TestCase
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

    private function base(array $target): array
    {
        return [
            'name' => '2027/2028',
            'start_date' => '2027-07-12',
            'end_date' => '2028-06-24',
            'confirm' => 1,
            'target' => $target,
        ];
    }

    public function test_kelas_tujuan_kosong_ditolak(): void
    {
        $payload = $this->base([Classroom::where('name', 'XI-1')->value('id') => 'XII-1']);

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $payload)
            ->assertSessionHasErrors('target');

        $this->assertSame(1, AcademicYear::count());
    }

    public function test_nama_tujuan_bentrok_dengan_kelas_tingkat_lain_ditolak(): void
    {
        $payload = $this->base([
            Classroom::where('name', 'X-1')->value('id') => 'XI-1',
            Classroom::where('name', 'XI-1')->value('id') => 'X-1',
        ]);

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $payload)
            ->assertSessionHasErrors('target');

        $this->assertSame(1, AcademicYear::count());
    }

    public function test_siswa_tinggal_kelas_harus_valid(): void
    {
        $payload = $this->base([
            Classroom::where('name', 'X-1')->value('id') => 'XI-1',
            Classroom::where('name', 'XI-1')->value('id') => 'XII-1',
        ]) + ['repeat' => [999999]];

        $this->actingAs($this->admin())->post(route('admin.promotion.store'), $payload)
            ->assertSessionHasErrors('repeat.0');

        $this->assertSame(1, AcademicYear::count());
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
Write-Host '=== FASE 6 FINAL SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'LANGKAH MANUAL (skrip tidak menyentuh .env):' -ForegroundColor Yellow
Write-Host '  1. Untuk produksi, ubah .env sesuai docs/PRODUKSI.md (APP_ENV=production, APP_DEBUG=false).'
Write-Host '  2. SESSION_SECURE_COOKIE=true dan APP_URL=https://... HANYA bila situs benar-benar memakai HTTPS.'
Write-Host '  3. Bila pakai XAMPP, isi BACKUP_MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe di .env, lalu uji: php artisan backup:run'
Write-Host '  4. Pastikan ekstensi PHP zip aktif (php.ini: extension=zip).'
Write-Host '  5. Scheduler harus berjalan tiap menit; backup otomatis berjalan lewat scheduler yang sama (02:00).'
Write-Host '  6. Salin isi storage/backups secara berkala ke tempat lain (disk eksternal atau awan).'
Write-Host '  7. Setelah mengubah .env jalankan: php artisan config:clear'