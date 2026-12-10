<#
  FASE 1b - B4 (materi privat), B6 (essay kosong), B7 (bobot), B8 (nilai akhir lengkap + hitung 0),
            B9 (unique index penugasan), B10 (kunci quiz periode arsip), B11 (draf quiz), README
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
$backupRoot = Join-Path $root ('_backup_fase1b_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))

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

Write-Host '=== FASE 1b: mulai menulis file ===' -ForegroundColor Green

# ---------------------------------------------------------------------------
# MIGRATION (B8, B9)
# ---------------------------------------------------------------------------

Write-ProjectFile 'database/migrations/2026_12_09_100000_add_unique_period_to_teaching_assignments.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cek penugasan ganda dulu supaya error-nya jelas, bukan pesan mentah dari database.
        $duplicates = DB::table('teaching_assignments')
            ->select('class_id', 'subject_id', 'semester', DB::raw('COUNT(*) as total'))
            ->groupBy('class_id', 'subject_id', 'semester')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $list = $duplicates
                ->map(fn ($d) => "kelas #{$d->class_id}, mapel #{$d->subject_id}, semester {$d->semester} ({$d->total} baris)")
                ->implode('; ');

            throw new RuntimeException(
                'Tidak bisa menambah unique index karena ada penugasan guru ganda: ' . $list . '. '
                . 'Bersihkan dulu lewat menu Penugasan Guru (hapus baris yang tidak dipakai, atau pindahkan data ke satu baris), lalu jalankan migrate lagi.'
            );
        }

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->unique(['class_id', 'subject_id', 'semester'], 'teaching_assignments_class_subject_semester_unique');
        });
    }

    public function down(): void
    {
        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropUnique('teaching_assignments_class_subject_semester_unique');
        });
    }
};
'@

Write-ProjectFile 'database/migrations/2026_12_09_100100_add_count_missing_as_zero_to_grading_weights.php' @'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grading_weights', function (Blueprint $table) {
            // Bila aktif: tugas lewat batas tanpa pengumpulan dan quiz tertutup tanpa dikerjakan dihitung 0.
            $table->boolean('count_missing_as_zero')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('grading_weights', function (Blueprint $table) {
            $table->dropColumn('count_missing_as_zero');
        });
    }
};
'@

# ---------------------------------------------------------------------------
# B4: materi ke disk privat
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Models/Material.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Material extends Model
{
    /** Berkas materi disimpan di disk privat; unduhan hanya lewat controller setelah cek akses. */
    public const DISK = 'local';

    protected $fillable = [
        'teaching_assignment_id', 'title', 'description', 'meeting_number',
        'material_type', 'file_path', 'file_name', 'file_size', 'video_url',
    ];

    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    public function getIsVideoAttribute(): bool
    {
        return $this->material_type === 'video';
    }

    public function getYoutubeIdAttribute(): ?string
    {
        if (! $this->video_url) {
            return null;
        }
        if (preg_match('~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{11})~', $this->video_url, $m)) {
            return $m[1];
        }
        return null;
    }

    public function getFileExtensionAttribute(): string
    {
        return strtoupper(pathinfo($this->file_name ?? '', PATHINFO_EXTENSION) ?: 'FILE');
    }

    public function getFileSizeLabelAttribute(): string
    {
        if (! $this->file_size) {
            return '';
        }
        return $this->file_size >= 1024
            ? round($this->file_size / 1024, 1) . ' MB'
            : $this->file_size . ' KB';
    }

    public function getFileExistsAttribute(): bool
    {
        return (bool) ($this->file_path && Storage::disk(self::DISK)->exists($this->file_path));
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/MaterialController.php' @'
<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Material;
use App\Models\TeachingAssignment;
use App\Support\CourseCard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MaterialController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $classroom = Classroom::whereHas('students', fn ($q) => $q->where('users.id', $user->id))
            ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
            ->with('academicYear')
            ->first();

        $assignments = $classroom
            ? TeachingAssignment::with(['subject', 'teacher', 'classroom'])
                ->where('class_id', $classroom->id)
                ->current()
                ->get()
                ->sortBy('subject.name')
                ->values()
            : collect();

        $allMaterials = Material::whereIn('teaching_assignment_id', $assignments->pluck('id'))
            ->orderBy('meeting_number')->orderBy('id')
            ->get()
            ->groupBy('teaching_assignment_id');

        $courses = $assignments->map(function ($ta, $i) use ($allMaterials) {
            $card = CourseCard::make($ta, $i);
            $materials = $allMaterials->get($ta->id, collect());
            $card['materials'] = $materials;
            $card['meetings'] = $materials->groupBy('meeting_number');

            return $card;
        })->values();

        $student = [
            'name' => $user->name,
            'class' => $classroom?->name ?? '-',
            'year' => $classroom?->academicYear?->name ?? '-',
        ];

        return view('materials.index', compact('student', 'courses'));
    }

    public function download(Request $request, Material $material)
    {
        abort_unless($material->material_type === 'file' && $material->file_path, 404);

        $allowed = DB::table('teaching_assignments as ta')
            ->join('class_members as cm', 'cm.class_id', '=', 'ta.class_id')
            ->where('cm.student_id', $request->user()->id)
            ->where('ta.id', $material->teaching_assignment_id)
            ->exists();
        abort_unless($allowed, 403);

        if (! Storage::disk(Material::DISK)->exists($material->file_path)) {
            return back()->with('error', 'Berkas ini belum tersedia. Minta guru untuk mengunggah ulang.');
        }

        return Storage::disk(Material::DISK)->download($material->file_path, $material->file_name);
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/TeacherMaterialController.php' @'
<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\TeachingAssignment;
use App\Support\CourseCard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TeacherMaterialController extends Controller
{
    private const MAX_KB = 10240; // 10 MB
    private const MIMES  = 'pdf,doc,docx,ppt,pptx,xls,xlsx,zip,jpg,jpeg,png,txt';

    /** Penugasan mengajar milik guru yang login. */
    private function mine(Request $request)
    {
        return TeachingAssignment::with(['subject', 'teacher', 'classroom'])
            ->where('teacher_id', $request->user()->id)
            ->current()
            ->get()
            ->sortBy(fn ($ta) => $ta->classroom->name . ' ' . $ta->subject->name)
            ->values();
    }

    private function authorizeMaterial(Request $request, Material $material): void
    {
        // Materi semester lama adalah arsip, tidak bisa diubah lagi.
        abort_unless(
            TeachingAssignment::whereKey($material->teaching_assignment_id)
                ->where('teacher_id', $request->user()->id)->current()->exists(),
            403
        );
    }

    public function index(Request $request)
    {
        $mine = $this->mine($request);

        if ($mine->isEmpty()) {
            return redirect()->route('guru.dashboard')
                ->with('error', 'Kamu belum punya penugasan mengajar. Hubungi admin.');
        }

        $courses = $mine->map(fn ($ta, $i) => CourseCard::make($ta, $i))->values();

        $currentId = (int) $request->query('subject', $courses->first()['id']);
        $current = $courses->firstWhere('id', $currentId) ?? $courses->first();

        $materials = Material::where('teaching_assignment_id', $current['id'])
            ->orderBy('meeting_number')->orderBy('id')->get();

        $counts = Material::selectRaw('teaching_assignment_id, COUNT(*) as c')
            ->whereIn('teaching_assignment_id', $courses->pluck('id'))
            ->groupBy('teaching_assignment_id')->pluck('c', 'teaching_assignment_id');

        $meetings = $materials->groupBy('meeting_number');
        $nextMeeting = ($materials->max('meeting_number') ?? 0) + 1;

        return view('teacher.materials', compact('courses', 'current', 'meetings', 'materials', 'counts', 'nextMeeting'));
    }

    public function store(Request $request)
    {
        $courseIds = $this->mine($request)->pluck('id')->all();
        $isVideo = $request->input('material_type') === 'video';

        $rules = [
            'teaching_assignment_id' => ['required', Rule::in($courseIds)],
            'material_type'          => ['required', Rule::in(['file', 'video'])],
            'title'                  => ['required', 'string', 'max:150'],
            'description'            => ['nullable', 'string', 'max:1000'],
            'meeting_number'         => ['required', 'integer', 'between:1,60'],
        ];
        $rules += $isVideo
            ? ['video_url' => ['required', 'url', 'max:255', $this->youtubeRule()]]
            : ['file' => ['required', 'file', 'mimes:' . self::MIMES, 'max:' . self::MAX_KB]];

        $data = $request->validate($rules, $this->messages());

        $row = [
            'teaching_assignment_id' => $data['teaching_assignment_id'],
            'material_type'          => $data['material_type'],
            'title'                  => $data['title'],
            'description'            => $data['description'] ?? null,
            'meeting_number'         => $data['meeting_number'],
        ];

        if ($isVideo) {
            $row['video_url'] = $data['video_url'];
        } else {
            $file = $request->file('file');
            $row['file_path'] = $file->store('materials/' . $data['teaching_assignment_id'], Material::DISK);
            $row['file_name'] = $file->getClientOriginalName();
            $row['file_size'] = (int) ceil($file->getSize() / 1024);
        }

        Material::create($row);

        return redirect()
            ->route('teacher.materials.index', ['subject' => $data['teaching_assignment_id']])
            ->with('success', 'Materi "' . $data['title'] . '" ditambahkan.');
    }

    public function update(Request $request, Material $material)
    {
        $this->authorizeMaterial($request, $material);

        $rules = [
            'title'          => ['required', 'string', 'max:150'],
            'description'    => ['nullable', 'string', 'max:1000'],
            'meeting_number' => ['required', 'integer', 'between:1,60'],
        ];
        $rules += $material->is_video
            ? ['video_url' => ['required', 'url', 'max:255', $this->youtubeRule()]]
            : ['file' => ['nullable', 'file', 'mimes:' . self::MIMES, 'max:' . self::MAX_KB]];

        $data = $request->validate($rules, $this->messages());

        $material->title = $data['title'];
        $material->description = $data['description'] ?? null;
        $material->meeting_number = $data['meeting_number'];

        if ($material->is_video) {
            $material->video_url = $data['video_url'];
        } elseif ($request->hasFile('file')) {
            if ($material->file_path) {
                Storage::disk(Material::DISK)->delete($material->file_path);
            }
            $file = $request->file('file');
            $material->file_path = $file->store('materials/' . $material->teaching_assignment_id, Material::DISK);
            $material->file_name = $file->getClientOriginalName();
            $material->file_size = (int) ceil($file->getSize() / 1024);
        }

        $material->save();

        return redirect()
            ->route('teacher.materials.index', ['subject' => $material->teaching_assignment_id])
            ->with('success', 'Materi diperbarui.');
    }

    public function destroy(Request $request, Material $material)
    {
        $this->authorizeMaterial($request, $material);

        $subject = $material->teaching_assignment_id;

        if ($material->file_path) {
            Storage::disk(Material::DISK)->delete($material->file_path);
        }
        $material->delete();

        return redirect()
            ->route('teacher.materials.index', ['subject' => $subject])
            ->with('success', 'Materi dihapus.');
    }

    /** Guru boleh mengunduh materinya sendiri, termasuk dari periode arsip. */
    public function download(Request $request, Material $material)
    {
        abort_unless($material->material_type === 'file' && $material->file_path, 404);
        abort_unless(
            TeachingAssignment::whereKey($material->teaching_assignment_id)
                ->where('teacher_id', $request->user()->id)->exists(),
            403
        );

        if (! Storage::disk(Material::DISK)->exists($material->file_path)) {
            return back()->with('error', 'Berkas materi tidak ditemukan. Unggah ulang lewat tombol Ubah.');
        }

        return Storage::disk(Material::DISK)->download($material->file_path, $material->file_name);
    }

    private function youtubeRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            $ok = preg_match('~^https?://((www|m)\.)?(youtube\.com|youtu\.be)/~i', $value)
                && preg_match('~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{11})~', $value);
            if (! $ok) {
                $fail('Masukkan tautan YouTube yang benar, contoh https://www.youtube.com/watch?v=XXXXXXXXXXX');
            }
        };
    }

    private function messages(): array
    {
        return [
            'file.required' => 'Pilih berkas yang akan diunggah.',
            'file.mimes'    => 'Jenis berkas tidak didukung. Gunakan PDF, DOC, PPT, XLS, ZIP, JPG, PNG, atau TXT.',
            'file.max'      => 'Ukuran berkas maksimal 10 MB.',
            'file.uploaded' => 'Unggahan gagal. Berkas mungkin melebihi batas server (cek php.ini).',
            'title.required' => 'Judul wajib diisi.',
            'video_url.required' => 'Tempel tautan YouTube.',
            'video_url.url' => 'Tautan video harus berupa URL yang benar.',
        ];
    }
}
'@

Write-ProjectFile 'app/Console/Commands/MoveMaterialsToPrivate.php' @'
<?php

namespace App\Console\Commands;

use App\Models\Material;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MoveMaterialsToPrivate extends Command
{
    protected $signature = 'materials:move-to-private {--dry-run : Hanya tampilkan yang akan dipindah, tanpa mengubah apa pun}';

    protected $description = 'Pindahkan berkas materi lama dari disk publik ke disk privat (aman dijalankan berulang)';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk(Material::DISK);
        $dry = (bool) $this->option('dry-run');

        $moved = 0;
        $already = 0;
        $missing = 0;

        foreach (Material::whereNotNull('file_path')->orderBy('id')->cursor() as $material) {
            $path = $material->file_path;

            if ($private->exists($path)) {
                // Sudah ada di disk privat; buang sisa salinan publik bila masih ada.
                if (! $dry && $public->exists($path)) {
                    $public->delete($path);
                }
                $already++;
                continue;
            }

            if (! $public->exists($path)) {
                $this->warn("Berkas tidak ditemukan di mana pun: {$path} (materi #{$material->id})");
                $missing++;
                continue;
            }

            if ($dry) {
                $this->line("Akan dipindah: {$path}");
                $moved++;
                continue;
            }

            $stream = $public->readStream($path);
            $private->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            if ($private->exists($path)) {
                $public->delete($path);
                $moved++;
            } else {
                $this->error("Gagal menyalin {$path}, berkas asli dibiarkan.");
            }
        }

        $this->info(($dry ? '[simulasi] ' : '') . "Dipindah: {$moved}, sudah privat: {$already}, hilang: {$missing}.");

        return self::SUCCESS;
    }
}
'@

Write-ProjectFile 'routes/materi.php' @'
<?php

use App\Http\Controllers\MaterialController;
use App\Http\Controllers\TeacherMaterialController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:siswa'])->group(function () {
    Route::get('/materials', [MaterialController::class, 'index'])->name('materials.index');
    Route::get('/materials/{material}/download', [MaterialController::class, 'download'])->name('materials.download');
});

Route::middleware(['auth', 'role:guru'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/materials', [TeacherMaterialController::class, 'index'])->name('materials.index');
    Route::post('/materials', [TeacherMaterialController::class, 'store'])->name('materials.store');
    Route::get('/materials/{material}/download', [TeacherMaterialController::class, 'download'])->name('materials.download');
    Route::put('/materials/{material}', [TeacherMaterialController::class, 'update'])->name('materials.update');
    Route::delete('/materials/{material}', [TeacherMaterialController::class, 'destroy'])->name('materials.destroy');
});
'@

Write-ProjectFile 'resources/views/teacher/materials.blade.php' @'
@extends('layouts.app')

@section('title', 'Materi')
@section('subtitle', 'Unggah berkas atau tautan video untuk tiap pertemuan.')

@section('content')
    <div class="mb-4 flex gap-1 overflow-x-auto">
        @foreach ($courses as $course)
            <a href="{{ route('teacher.materials.index', ['subject' => $course['id']]) }}" class="tab {{ $course['id'] === $current['id'] ? 'tab-active' : '' }}">
                {{ $course['subject'] }} &middot; {{ $course['class'] }} <span class="ml-1 text-muted">{{ $counts[$course['id']] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <div class="grid gap-5 lg:grid-cols-5">
        <form method="POST" action="{{ route('teacher.materials.store') }}" enctype="multipart/form-data" class="card space-y-4 self-start lg:col-span-2">
            @csrf
            <input type="hidden" name="teaching_assignment_id" value="{{ $current['id'] }}">
            <h2 class="card-title">Tambah materi</h2>
            <div>
                <label class="label">Jenis</label>
                <select name="material_type" class="input" id="material-type">
                    <option value="file" @selected(old('material_type') !== 'video')>Berkas</option>
                    <option value="video" @selected(old('material_type') === 'video')>Video YouTube</option>
                </select>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <label class="label">Pertemuan<input type="number" name="meeting_number" min="1" max="60" value="{{ old('meeting_number', $nextMeeting) }}" class="input mt-1.5" required></label>
                <label class="label col-span-2">Judul<input type="text" name="title" maxlength="150" value="{{ old('title') }}" class="input mt-1.5" required></label>
            </div>
            <div>
                <label class="label">Deskripsi (opsional)</label>
                <textarea name="description" rows="2" maxlength="1000" class="input">{{ old('description') }}</textarea>
            </div>
            <div id="file-field">
                <label class="label">Berkas</label>
                <input type="file" name="file" class="input">
                <p class="hint">PDF, Word, PowerPoint, Excel, ZIP, gambar, atau TXT. Maksimal 10 MB.</p>
            </div>
            <div id="video-field" hidden>
                <label class="label">Tautan YouTube</label>
                <input type="url" name="video_url" value="{{ old('video_url') }}" class="input" placeholder="https://www.youtube.com/watch?v=...">
            </div>
            <button type="submit" class="btn btn-primary w-full">Simpan Materi</button>
        </form>

        <div class="space-y-4 lg:col-span-3">
            @forelse ($meetings as $number => $items)
                <div class="card">
                    <h3 class="card-title mb-3">Pertemuan {{ $number }}</h3>
                    @foreach ($items as $material)
                        <div class="border-b border-line py-3 last:border-0">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="font-semibold">
                                        <span class="badge {{ $material->is_video ? 'badge-danger' : 'badge-primary' }} mr-1">{{ $material->is_video ? 'VIDEO' : $material->file_extension }}</span>
                                        {{ $material->title }}
                                    </div>
                                    @if ($material->description)
                                        <div class="text-[13px] text-muted">{{ $material->description }}</div>
                                    @endif
                                    <div class="break-all text-[12.5px] text-muted">
                                        @if ($material->is_video)
                                            {{ $material->video_url }}
                                        @else
                                            {{ $material->file_name }} &middot; {{ $material->file_size_label }}
                                            @unless ($material->file_exists)
                                                <span class="badge badge-warning">Berkas hilang</span>
                                            @endunless
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if ($material->is_video)
                                        <a href="{{ $material->video_url }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Buka</a>
                                    @elseif ($material->file_exists)
                                        <a href="{{ route('teacher.materials.download', $material) }}" class="btn btn-ghost btn-sm">Unduh</a>
                                    @endif
                                    <form method="POST" action="{{ route('teacher.materials.destroy', $material) }}" data-confirm="Hapus materi {{ $material->title }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </div>
                            <details class="mt-1 text-sm">
                                <summary class="cursor-pointer font-semibold text-brand">Ubah</summary>
                                <form method="POST" action="{{ route('teacher.materials.update', $material) }}" enctype="multipart/form-data" class="mt-3 space-y-3 rounded-xl bg-canvas p-4">
                                    @csrf
                                    @method('PUT')
                                    <div class="grid grid-cols-3 gap-3">
                                        <label class="label">Pertemuan<input type="number" name="meeting_number" min="1" max="60" value="{{ $material->meeting_number }}" class="input mt-1.5" required></label>
                                        <label class="label col-span-2">Judul<input type="text" name="title" maxlength="150" value="{{ $material->title }}" class="input mt-1.5" required></label>
                                    </div>
                                    <textarea name="description" rows="2" maxlength="1000" class="input" placeholder="Deskripsi">{{ $material->description }}</textarea>
                                    @if ($material->is_video)
                                        <input type="url" name="video_url" value="{{ $material->video_url }}" class="input" required>
                                    @else
                                        <label class="label">Ganti berkas (opsional)<input type="file" name="file" class="input mt-1.5"></label>
                                    @endif
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                                </form>
                            </details>
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="empty">Belum ada materi untuk mapel ini.</p>
            @endforelse
        </div>
    </div>

    <script>
        (function () {
            var type = document.getElementById('material-type');
            function sync() {
                document.getElementById('file-field').hidden = type.value !== 'file';
                document.getElementById('video-field').hidden = type.value !== 'video';
            }
            type.addEventListener('change', sync);
            sync();
        })();
    </script>
@endsection
'@

Write-ProjectFile 'database/seeders/LearningSeeder.php' @'
<?php

namespace Database\Seeders;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\GradingWeight;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Data contoh untuk materi, tugas, ujian, dan bobot nilai (memakai data akademik asli). */
class LearningSeeder extends Seeder
{
    private const VIDEO = 'QnQe0xW_JY4';

    public function run(): void
    {
        $teacher = User::where('email', 'guru@sekolah.test')->first();
        $class = Classroom::where('name', 'X-1')->orderByDesc('academic_year_id')->first();

        if (! $teacher || ! $class) {
            $this->command?->warn('Jalankan UserSeeder dan AcademicSeeder dulu.');

            return;
        }

        // Tambah beberapa penugasan agar contoh data lebih lengkap.
        foreach (['BIG', 'FIS', 'KIM'] as $code) {
            $subject = Subject::where('code', $code)->first();
            if ($subject) {
                TeachingAssignment::firstOrCreate([
                    'teacher_id' => $teacher->id,
                    'class_id' => $class->id,
                    'subject_id' => $subject->id,
                ]);
            }
        }

        $student = User::where('email', 'siswa@sekolah.test')->first();

        $assignments = TeachingAssignment::with('subject')
            ->where('teacher_id', $teacher->id)
            ->orderBy('id')
            ->get();

        foreach ($assignments as $index => $ta) {
            $this->seedMaterials($ta);
            $task = $this->seedTasks($ta);

            if ($index === 0) {
                $this->seedQuiz($ta);

                GradingWeight::firstOrCreate(
                    ['teaching_assignment_id' => $ta->id],
                    ['assignment_weight' => 40, 'quiz_weight' => 60]
                );

                if ($student && $task) {
                    $this->seedSubmission($task, $student);
                }
            }
        }
    }

    private function seedMaterials(TeachingAssignment $ta): void
    {
        if (Material::where('teaching_assignment_id', $ta->id)->exists()) {
            return;
        }

        $name = $ta->subject->name;

        $rows = [
            [1, 'Pengantar ' . $name, 'Ringkasan pertemuan pertama.', 'file'],
            [1, 'Video: Pengantar ' . $name, 'Video penjelasan singkat.', 'video'],
            [2, 'Latihan ' . $name, 'Soal latihan pertemuan kedua.', 'file'],
        ];

        foreach ($rows as $n => [$meeting, $title, $description, $type]) {
            $data = [
                'teaching_assignment_id' => $ta->id,
                'meeting_number' => $meeting,
                'title' => $title,
                'description' => $description,
                'material_type' => $type,
            ];

            if ($type === 'video') {
                $data['video_url'] = 'https://www.youtube.com/watch?v=' . self::VIDEO;
            } else {
                $path = 'materials/' . $ta->id . '/mat' . $n . '-pertemuan-' . $meeting . '.txt';
                Storage::disk(Material::DISK)->put($path, "Materi contoh: {$title}\n\nBerkas ini dibuat oleh seeder.");

                $data['file_path'] = $path;
                $data['file_name'] = 'pertemuan-' . $meeting . '-' . Str::slug($name) . '.txt';
                $data['file_size'] = 1;
            }

            Material::create($data);
        }
    }

    private function seedTasks(TeachingAssignment $ta): ?Assignment
    {
        $existing = Assignment::where('teaching_assignment_id', $ta->id)->orderBy('id')->first();
        if ($existing) {
            return $existing;
        }

        $name = $ta->subject->name;

        $task = Assignment::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Tugas 1: Latihan ' . $name,
            'instructions' => "Kerjakan latihan {$name}, lalu unggah jawabanmu.",
            'deadline_at' => now()->addDays(7),
            'is_published' => true,
        ]);

        Assignment::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Tugas 2: Proyek ' . $name,
            'instructions' => 'Draf tugas, belum dipublikasikan.',
            'deadline_at' => now()->addDays(21),
            'is_published' => false,
        ]);

        return $task;
    }

    private function seedQuiz(TeachingAssignment $ta): void
    {
        if (Quiz::where('teaching_assignment_id', $ta->id)->exists()) {
            return;
        }

        $quiz = Quiz::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Kuis 1: ' . $ta->subject->name,
            'description' => 'Kuis contoh dari seeder.',
            'start_at' => now()->subDay(),
            'end_at' => now()->addDays(30),
            'duration_minutes' => 30,
            'is_published' => true,
        ]);

        $bank = [
            ['2 + 3 = ...', ['4', '5', '6', '7'], 1],
            ['Hasil dari 10 x 3 adalah ...', ['20', '30', '40', '50'], 1],
            ['Campuran warna biru dan kuning menghasilkan ...', ['Hijau', 'Ungu', 'Oranye', 'Merah'], 0],
        ];

        foreach ($bank as $order => [$text, $options, $correct]) {
            $question = $quiz->questions()->create([
                'question_text' => $text,
                'sort_order' => $order + 1,
            ]);

            foreach ($options as $index => $option) {
                $question->options()->create([
                    'option_text' => $option,
                    'is_correct' => $index === $correct,
                ]);
            }
        }
    }

    private function seedSubmission(Assignment $task, User $student): void
    {
        if (Submission::where('assignment_id', $task->id)->where('student_id', $student->id)->exists()) {
            return;
        }

        $path = 'submissions/' . $task->id . '/seed01_jawaban-siswa.txt';
        Storage::disk('local')->put($path, 'Jawaban contoh siswa (dibuat oleh seeder).');

        Submission::create([
            'assignment_id' => $task->id,
            'student_id' => $student->id,
            'file_path' => $path,
            'note' => 'Contoh pengumpulan dari seeder.',
            'submitted_at' => now()->subHour(),
            'score' => 85,
            'feedback' => 'Bagus, pertahankan.',
            'graded_at' => now(),
        ]);
    }
}
'@

# ---------------------------------------------------------------------------
# B8: nilai akhir lengkap + hitung 0
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Models/GradingWeight.php' @'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradingWeight extends Model
{
    protected $table = 'grading_weights';

    protected $fillable = [
        'teaching_assignment_id', 'assignment_weight', 'quiz_weight',
        'uts_weight', 'uas_weight', 'count_missing_as_zero',
    ];

    protected function casts(): array
    {
        return ['count_missing_as_zero' => 'boolean'];
    }

    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }
}
'@

Write-ProjectFile 'app/Support/GradeCalculator.php' @'
<?php

namespace App\Support;

use App\Models\GradingWeight;

class GradeCalculator
{
    /** Bobot bawaan (persen) bila guru belum menyimpan bobot. */
    public const DEFAULTS = ['assignment' => 20, 'quiz' => 20, 'uts' => 30, 'uas' => 30];

    public const LABELS = ['assignment' => 'Tugas', 'quiz' => 'Quiz', 'uts' => 'UTS', 'uas' => 'UAS'];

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
}
'@

Write-ProjectFile 'app/Support/Gradebook.php' @'
<?php

namespace App\Support;

use App\Models\ExamScore;
use App\Models\GradingWeight;
use Illuminate\Support\Facades\DB;

/** Sumber tunggal perhitungan nilai, dipakai rekap guru dan halaman nilai siswa. */
class Gradebook
{
    public static function forAssignment(int $id): array
    {
        $saved = GradingWeight::where('teaching_assignment_id', $id)->first();
        $weights = GradeCalculator::weights($saved);
        $zeroMissing = GradeCalculator::countsMissingAsZero($saved);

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

        $rows = $students->map(function ($student) use ($quizzes, $tasks, $exams, $weights, $zeroMissing, $closedTasks, $closedQuizzes, $submitted, $attempted) {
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
            ];
        });

        return ['weights' => $weights, 'zero_missing' => $zeroMissing, 'rows' => $rows];
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Admin/SemesterController.php' @'
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\GradingWeight;
use App\Models\TeachingAssignment;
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
        ]);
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

# ---------------------------------------------------------------------------
# B7 + B8: bobot nilai
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Teacher/GradingWeightController.php' @'
<?php

namespace App\Http\Controllers\Teacher;

use App\Models\GradingWeight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class GradingWeightController extends TeacherController
{
    private const KEYS = ['assignment_weight', 'quiz_weight', 'uts_weight', 'uas_weight'];

    public function index(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        return view('assessment.weights.index', [
            'labels' => $this->assignmentLabels($ids),
            'weights' => GradingWeight::whereIn('teaching_assignment_id', $ids)->get()->keyBy('teaching_assignment_id'),
        ]);
    }

    public function update(Request $request, int $assignment): RedirectResponse
    {
        // Harus milik guru ini (semua periode), tetapi hanya periode berjalan yang boleh diubah.
        abort_unless(in_array($assignment, $this->teachingAssignmentIds($request, false), true), 403);

        if (! in_array($assignment, $this->teachingAssignmentIds($request), true)) {
            return back()->with('error', 'Bobot nilai periode arsip tidak bisa diubah.');
        }

        $rule = ['required', 'integer', 'between:0,100'];
        $data = $request->validate([
            'assignment_weight' => $rule,
            'quiz_weight' => $rule,
            'uts_weight' => $rule,
            'uas_weight' => $rule,
            'count_missing_as_zero' => ['nullable', 'boolean'],
        ]);

        $weights = array_map('intval', Arr::only($data, self::KEYS));

        if (array_sum($weights) !== 100) {
            return back()->withInput()->withErrors(['weight' => 'Total bobot harus tepat 100%.']);
        }

        GradingWeight::updateOrCreate(
            ['teaching_assignment_id' => $assignment],
            $weights + ['count_missing_as_zero' => $request->boolean('count_missing_as_zero')]
        );

        return back()->with('status', 'Bobot nilai disimpan.');
    }
}
'@

Write-ProjectFile 'resources/views/assessment/weights/index.blade.php' @'
@extends('layouts.app')

@section('title', 'Bobot Nilai')
@section('subtitle', 'Atur porsi tiap komponen. Totalnya harus 100%.')

@section('content')
    <div class="grid gap-4 xl:grid-cols-2">
        @forelse ($labels as $id => $label)
            @php
                $saved = $weights->get($id);
                $current = \App\Support\GradeCalculator::weights($saved);
            @endphp
            <form method="POST" action="{{ route('teacher.weights.update', $id) }}" class="card weight-form">
                @csrf
                @method('PUT')
                <div class="card-head">
                    <h2 class="card-title">{{ $label }}</h2>
                    @unless ($saved)
                        <span class="badge badge-muted">Belum disimpan</span>
                    @endunless
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                        <label class="label">{{ $name }} (%)
                            <input type="number" name="{{ $key }}_weight" min="0" max="100" value="{{ $current[$key] }}" class="input mt-1.5" required>
                        </label>
                    @endforeach
                </div>

                <div class="mt-4">
                    <input type="hidden" name="count_missing_as_zero" value="0">
                    <label class="inline-flex items-start gap-2 text-sm">
                        <input type="checkbox" name="count_missing_as_zero" value="1" class="mt-0.5 h-4 w-4 accent-brand" @checked($saved?->count_missing_as_zero)>
                        <span>Hitung <b>0</b> untuk tugas yang lewat batas tanpa pengumpulan dan quiz yang sudah ditutup tanpa dikerjakan.</span>
                    </label>
                    <p class="hint">Bila tidak dicentang, tugas dan quiz yang tidak dikerjakan diabaikan dari rata-rata.</p>
                </div>

                <div class="mt-4 flex items-center justify-between">
                    <span class="text-sm">Total <b class="total"></b>%</span>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                </div>
            </form>
        @empty
            <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
        @endforelse
    </div>

    <script>
        document.querySelectorAll('.weight-form').forEach(function (form) {
            function sum() {
                var total = 0;
                form.querySelectorAll('input[type=number]').forEach(function (i) { total += parseInt(i.value, 10) || 0; });
                var out = form.querySelector('.total');
                out.textContent = total;
                out.style.color = total === 100 ? '#08704f' : '#c92a2f';
                var button = form.querySelector('button[type=submit]');
                button.disabled = total !== 100;
                button.style.opacity = total === 100 ? 1 : .5;
            }
            form.addEventListener('input', sum);
            sum();
        });
    </script>
@endsection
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
                    <p class="hint">
                        @if ($book['zero_missing'])
                            Tugas dan quiz yang tidak dikerjakan dihitung 0.
                        @else
                            Tugas dan quiz yang tidak dikerjakan diabaikan dari rata-rata.
                        @endif
                        Nilai akhir "Belum lengkap" berarti masih ada komponen berbobot yang kosong.
                    </p>
                </div>
                @if ($running)
                    <a href="{{ route('teacher.weights.index') }}" class="btn btn-ghost btn-sm">Ubah bobot</a>
                @endif
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th class="text-right">Tugas</th><th class="text-right">Quiz</th><th>UTS</th><th>UAS</th><th class="text-right">Nilai akhir</th></tr></thead>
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
                                <td class="text-right font-bold">
                                    {{ $fmt($row['final']) }}
                                    @unless ($row['complete'])
                                        <span class="badge badge-warning ml-1">Belum lengkap</span>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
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

Write-ProjectFile 'resources/views/assessment/student/grades.blade.php' @'
@extends('layouts.app')

@section('title', 'Nilai Saya')
@section('subtitle', 'Nilai akhir dihitung dari komponen yang sudah dinilai.')

@section('content')
    @php $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2); @endphp

    @include('assessment.partials.period')

    <div class="space-y-4">
        @forelse ($subjects as $subject)
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">{{ $subject['label'] }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($subject['row']['complete'])
                            <span class="badge badge-warning">Belum lengkap</span>
                        @endunless
                        <span class="badge badge-primary text-sm">Nilai akhir {{ $fmt($subject['row']['final']) }}</span>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                        <div class="rounded-xl bg-canvas p-4">
                            <div class="stat-label">{{ $name }} &middot; {{ $subject['weights'][$key] }}%</div>
                            <div class="mt-1 text-xl font-bold">{{ $fmt($subject['row']['scores'][$key]) }}</div>
                        </div>
                    @endforeach
                </div>
                @unless ($subject['row']['complete'])
                    <p class="hint">Nilai akhir sementara: masih ada komponen berbobot yang belum bernilai.</p>
                @endunless
                @if ($subject['row']['tasks']->isNotEmpty() || $subject['row']['quizzes']->isNotEmpty())
                    <details class="mt-4 text-sm">
                        <summary class="cursor-pointer font-semibold text-brand">Rincian tugas dan quiz</summary>
                        <table class="table mt-2">
                            <tbody>
                                @foreach (['Tugas' => $subject['row']['tasks'], 'Quiz' => $subject['row']['quizzes']] as $kind => $items)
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
# B6: nilai essay (semua essay kosong tidak lagi error)
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Teacher/QuizResultController.php' @'
<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Support\QuizScore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuizResultController extends TeacherController
{
    public function show(Request $request, Quiz $quiz): View
    {
        $this->authorizeQuiz($request, $quiz);

        $classId = DB::table('teaching_assignments')
            ->where('id', $quiz->teaching_assignment_id)
            ->value('class_id');

        // Semua siswa di kelas ini, termasuk yang belum mengerjakan.
        $rows = DB::table('class_members as cm')
            ->join('users as u', 'u.id', '=', 'cm.student_id')
            ->leftJoin('quiz_attempts as qa', function ($join) use ($quiz) {
                $join->on('qa.student_id', '=', 'u.id')->where('qa.quiz_id', '=', $quiz->id);
            })
            ->where('cm.class_id', $classId)
            ->orderBy('u.name')
            ->get(['u.id as student_id', 'u.name', 'qa.id as attempt_id', 'qa.started_at', 'qa.submitted_at', 'qa.score']);

        $scores = $rows->whereNotNull('score')->pluck('score')->map(fn ($score) => (float) $score);

        return view('assessment.quizzes.results', [
            'quiz' => $quiz,
            'label' => $this->assignmentLabels([$quiz->teaching_assignment_id])[$quiz->teaching_assignment_id] ?? '-',
            'rows' => $rows,
            'hasEssay' => $quiz->questions()->where('type', 'essay')->exists(),
            'stats' => [
                'students' => $rows->count(),
                'finished' => $rows->whereNotNull('submitted_at')->count(),
                'average' => $scores->isEmpty() ? null : $scores->avg(),
                'highest' => $scores->isEmpty() ? null : $scores->max(),
                'lowest' => $scores->isEmpty() ? null : $scores->min(),
            ],
        ]);
    }

    public function review(Request $request, Quiz $quiz, QuizAttempt $attempt): View
    {
        $this->authorizeAttempt($request, $quiz, $attempt);

        return view('assessment.quizzes.review', [
            'quiz' => $quiz,
            'attempt' => $attempt->load('student'),
            'questions' => $quiz->questions()->where('type', 'essay')->orderBy('sort_order')->get(),
            'answers' => $attempt->answers()->get()->keyBy('question_id'),
        ]);
    }

    public function grade(Request $request, Quiz $quiz, QuizAttempt $attempt): RedirectResponse
    {
        $this->authorizeAttempt($request, $quiz, $attempt);

        $data = $request->validate(
            ['scores' => ['nullable', 'array'], 'scores.*' => ['nullable', 'numeric', 'between:0,100']],
            ['scores.*.numeric' => 'Nilai essay harus berupa angka.', 'scores.*.between' => 'Nilai harus 0 sampai 100.']
        );

        $scores = $data['scores'] ?? [];

        // Hanya essay yang benar-benar dijawab siswa yang wajib dinilai.
        $answers = $attempt->answers()->whereNotNull('essay_text')->get();

        if ($answers->contains(fn ($answer) => ($scores[$answer->id] ?? null) === null)) {
            return back()->withInput()
                ->withErrors(['scores' => 'Semua jawaban essay yang diisi siswa harus diberi nilai.']);
        }

        DB::transaction(function () use ($attempt, $answers, $scores) {
            foreach ($answers as $answer) {
                $answer->update(['essay_score' => $scores[$answer->id]]);
            }
            QuizScore::refresh($attempt);
        });

        return redirect()->route('teacher.quizzes.results', $quiz)->with('status', 'Nilai essay disimpan.');
    }

    private function authorizeAttempt(Request $request, Quiz $quiz, QuizAttempt $attempt): void
    {
        $this->authorizeQuiz($request, $quiz);
        abort_unless((int) $attempt->quiz_id === (int) $quiz->id && $attempt->submitted_at, 404);
    }
}
'@

Write-ProjectFile 'resources/views/assessment/quizzes/review.blade.php' @'
@extends('layouts.app')

@section('title', 'Periksa Essay')
@section('subtitle', $attempt->student->name.' | '.$quiz->title)

@section('content')
    @php $answered = $answers->filter(fn ($answer) => $answer->essay_text !== null); @endphp

    <div class="max-w-3xl">
        <a href="{{ route('teacher.quizzes.results', $quiz) }}" class="btn btn-ghost btn-sm mb-4">&larr; Hasil quiz</a>

        <form method="POST" action="{{ route('teacher.quizzes.grade', [$quiz, $attempt]) }}" class="space-y-4">
            @csrf
            @method('PUT')

            @foreach ($questions as $question)
                @php $answer = $answers->get($question->id); @endphp
                <div class="card">
                    <p class="text-sm font-semibold whitespace-pre-line">{{ $question->question_text }}</p>
                    @if ($answer && $answer->essay_text !== null)
                        <div class="mt-3 whitespace-pre-line rounded-xl bg-canvas p-4 text-sm">{{ $answer->essay_text }}</div>
                        <label class="label mt-4">Nilai (0-100)</label>
                        <input type="number" name="scores[{{ $answer->id }}]" min="0" max="100" step="0.01" required
                               value="{{ old('scores.'.$answer->id, $answer->essay_score) }}" class="input !w-32">
                    @else
                        <p class="mt-3 text-sm text-muted">Tidak dijawab (bernilai 0).</p>
                    @endif
                </div>
            @endforeach

            @if ($answered->isNotEmpty())
                <button type="submit" class="btn btn-primary">Simpan Nilai</button>
            @else
                <div class="notice notice-warning">Siswa tidak menjawab satu pun essay, jadi tidak ada yang perlu dinilai.</div>
            @endif
        </form>
    </div>
@endsection
'@

# ---------------------------------------------------------------------------
# B10: kunci quiz periode arsip
# ---------------------------------------------------------------------------

Write-ProjectFile 'app/Http/Controllers/Teacher/TeacherController.php' @'
<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dasar untuk semua controller guru di modul quiz.
 * Pengecekan role dan kepemilikan dikumpulkan di sini supaya mudah diganti
 * dengan middleware role milik Aldo nanti.
 */
abstract class TeacherController extends Controller
{
    /**
     * ID teaching_assignments milik guru yang sedang login (hanya guru yang boleh masuk).
     * Secara bawaan hanya periode berjalan (tahun ajaran aktif + semester aktif).
     * Pakai $activeOnly = false untuk semua periode, misalnya mengecek kepemilikan.
     */
    protected function teachingAssignmentIds(Request $request, bool $activeOnly = true): array
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'guru', 403);

        $query = DB::table('teaching_assignments as ta')->where('ta.teacher_id', $user->id);

        if ($activeOnly) {
            $query->join('classes as c', 'c.id', '=', 'ta.class_id')
                ->join('academic_years as ay', 'ay.id', '=', 'c.academic_year_id')
                ->where('ay.is_active', true)
                ->whereColumn('ta.semester', 'ay.active_semester');
        }

        return array_map('intval', $query->pluck('ta.id')->all());
    }

    /** Hentikan dengan 403 kalau quiz ini bukan milik guru yang login (semua periode). */
    protected function authorizeQuiz(Request $request, Quiz $quiz): void
    {
        abort_unless(
            in_array((int) $quiz->teaching_assignment_id, $this->teachingAssignmentIds($request, false), true),
            403
        );
    }

    /**
     * Untuk aksi yang mengubah quiz (ubah, hapus, tambah/ubah/hapus soal):
     * milik guru ini dan periodenya harus periode berjalan.
     * Mengembalikan redirect berisi pesan bila periodenya arsip, atau null bila boleh lanjut.
     */
    protected function guardEditableQuiz(Request $request, Quiz $quiz): ?RedirectResponse
    {
        $this->authorizeQuiz($request, $quiz);

        if (in_array((int) $quiz->teaching_assignment_id, $this->teachingAssignmentIds($request), true)) {
            return null;
        }

        return redirect()->route('teacher.quizzes.results', $quiz)
            ->with('error', 'Quiz dari periode arsip hanya bisa dilihat, tidak bisa diubah.');
    }

    /** Daftar label "Mapel - Kelas" untuk dropdown, kuncinya teaching_assignment_id. */
    protected function assignmentLabels(array $ids): array
    {
        return DB::table('teaching_assignments as ta')
            ->join('classes as c', 'c.id', '=', 'ta.class_id')
            ->join('subjects as s', 's.id', '=', 'ta.subject_id')
            ->whereIn('ta.id', $ids)
            ->orderBy('s.name')
            ->get(['ta.id', 'c.name as class_name', 's.name as subject_name'])
            ->mapWithKeys(fn ($row) => [$row->id => $row->subject_name . ' - ' . $row->class_name])
            ->all();
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Teacher/QuizController.php' @'
<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuizController extends TeacherController
{
    public function index(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        $quizzes = Quiz::whereIn('teaching_assignment_id', $ids)
            ->withCount('questions')
            ->latest('start_at')
            ->get();

        return view('assessment.quizzes.index', [
            'quizzes' => $quizzes,
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function create(Request $request): View
    {
        $ids = $this->teachingAssignmentIds($request);

        return view('assessment.quizzes.create', [
            'quiz' => new Quiz([
                'duration_minutes' => 60,
                'teaching_assignment_id' => (int) $request->query('ta'),
                'start_at' => now()->addDay()->setTime(7, 0),
                'end_at' => now()->addDays(3)->setTime(23, 59),
            ]),
            'labels' => $this->assignmentLabels($ids),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = $this->teachingAssignmentIds($request);
        // Quiz baru selalu draf: belum ada soal yang bisa dikerjakan.
        $quiz = Quiz::create(['is_published' => false] + $this->validatedData($request, $ids));

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Quiz dibuat. Sekarang tambahkan soal.');
    }

    public function edit(Request $request, Quiz $quiz): View|RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        $ids = $this->teachingAssignmentIds($request);

        return view('assessment.quizzes.edit', [
            'quiz' => $quiz,
            'locked' => QuizAttempt::where('quiz_id', $quiz->id)->exists(),
            'labels' => $this->assignmentLabels($ids),
            'questions' => $quiz->questions()
                ->orderBy('sort_order')
                ->with(['options' => fn ($query) => $query->orderBy('id')])
                ->get(),
        ]);
    }

    public function update(Request $request, Quiz $quiz): RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        $ids = $this->teachingAssignmentIds($request);
        $data = $this->validatedData($request, $ids);

        if ($data['is_published'] && ! $quiz->questions()->exists()) {
            return back()
                ->withInput()
                ->withErrors(['is_published' => 'Tambahkan minimal satu soal sebelum quiz dipublikasikan.']);
        }

        if ((int) $data['teaching_assignment_id'] !== (int) $quiz->teaching_assignment_id
            && QuizAttempt::where('quiz_id', $quiz->id)->exists()) {
            return back()->withErrors(['quiz' => 'Quiz yang sudah dikerjakan tidak bisa dipindah ke kelas lain.']);
        }

        $quiz->update($data);

        return redirect()
            ->route('teacher.quizzes.edit', $quiz)
            ->with('status', 'Quiz diperbarui.');
    }

    public function destroy(Request $request, Quiz $quiz): RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        if (QuizAttempt::where('quiz_id', $quiz->id)->exists()) {
            return back()->withErrors(['quiz' => 'Quiz ini sudah dikerjakan siswa, jadi tidak bisa dihapus.']);
        }
        $quiz->delete();

        return redirect()
            ->route('teacher.quizzes.index')
            ->with('status', 'Quiz dihapus.');
    }

    private function validatedData(Request $request, array $ids): array
    {
        $data = $request->validate([
            'teaching_assignment_id' => ['required', Rule::in($ids)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
        ]);

        $data['is_published'] = $request->boolean('is_published');

        return $data;
    }
}
'@

Write-ProjectFile 'app/Http/Controllers/Teacher/QuestionController.php' @'
<?php

namespace App\Http\Controllers\Teacher;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuestionController extends TeacherController
{
    private const LOCKED = 'Soal terkunci karena quiz sudah dikerjakan siswa, supaya nilai yang sudah keluar tetap adil.';

    public function store(Request $request, Quiz $quiz): RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return back()->withErrors(['question' => self::LOCKED]);
        }

        $data = $this->validatedData($request);

        DB::transaction(function () use ($quiz, $data) {
            $question = $quiz->questions()->create([
                'question_text' => $data['question_text'],
                'type' => $data['type'],
                'sort_order' => ((int) $quiz->questions()->max('sort_order')) + 1,
            ]);

            if ($data['type'] === 'pg') {
                foreach ($data['options'] as $index => $text) {
                    $question->options()->create([
                        'option_text' => $text,
                        'is_correct' => $index === (int) $data['correct'],
                    ]);
                }
            }
        });

        return redirect()->route('teacher.quizzes.edit', $quiz)->with('status', 'Soal ditambahkan.');
    }

    public function edit(Request $request, Quiz $quiz, Question $question): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz, $question)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return redirect()->route('teacher.quizzes.edit', $quiz)->withErrors(['question' => self::LOCKED]);
        }

        $question->load(['options' => fn ($query) => $query->orderBy('id')]);

        return view('assessment.questions.edit', ['quiz' => $quiz, 'question' => $question]);
    }

    public function update(Request $request, Quiz $quiz, Question $question): RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz, $question)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return redirect()->route('teacher.quizzes.edit', $quiz)->withErrors(['question' => self::LOCKED]);
        }

        // Jenis soal tidak bisa diganti; hapus lalu buat baru bila perlu.
        $request->merge(['type' => $question->type]);
        $data = $this->validatedData($request);

        DB::transaction(function () use ($question, $data) {
            $question->update(['question_text' => $data['question_text']]);

            if ($data['type'] === 'pg') {
                foreach ($question->options()->orderBy('id')->get()->values() as $index => $option) {
                    $option->update([
                        'option_text' => $data['options'][$index] ?? $option->option_text,
                        'is_correct' => $index === (int) $data['correct'],
                    ]);
                }
            }
        });

        return redirect()->route('teacher.quizzes.edit', $quiz)->with('status', 'Soal diperbarui.');
    }

    public function destroy(Request $request, Quiz $quiz, Question $question): RedirectResponse
    {
        if ($redirect = $this->guard($request, $quiz, $question)) {
            return $redirect;
        }

        if ($this->locked($quiz)) {
            return back()->withErrors(['question' => self::LOCKED]);
        }

        $question->delete();

        if ($quiz->is_published && ! $quiz->questions()->exists()) {
            $quiz->update(['is_published' => false]);
        }

        return redirect()->route('teacher.quizzes.edit', $quiz)->with('status', 'Soal dihapus.');
    }

    private function locked(Quiz $quiz): bool
    {
        return QuizAttempt::where('quiz_id', $quiz->id)->exists();
    }

    /**
     * Quiz harus milik guru yang login dan berada di periode berjalan,
     * serta soal harus bagian dari quiz itu. Mengembalikan redirect bila periodenya arsip.
     */
    private function guard(Request $request, Quiz $quiz, ?Question $question = null): ?RedirectResponse
    {
        if ($redirect = $this->guardEditableQuiz($request, $quiz)) {
            return $redirect;
        }

        abort_if($question && (int) $question->quiz_id !== (int) $quiz->id, 404);

        return null;
    }

    private function validatedData(Request $request): array
    {
        $request->mergeIfMissing(['type' => 'pg']);

        $rules = [
            'type' => ['required', 'in:pg,essay'],
            'question_text' => ['required', 'string'],
        ];

        if ($request->input('type') === 'pg') {
            $rules += [
                'options' => ['required', 'array', 'size:4'],
                'options.*' => ['required', 'string', 'max:255'],
                'correct' => ['required', 'integer', 'in:0,1,2,3'],
            ];
        }

        return $request->validate($rules, [
            'question_text.required' => 'Teks soal wajib diisi.',
            'options.*.required' => 'Keempat pilihan jawaban wajib diisi.',
            'correct.required' => 'Tandai satu jawaban yang benar.',
        ]);
    }
}
'@

# ---------------------------------------------------------------------------
# B11: draf jawaban quiz dibersihkan
# ---------------------------------------------------------------------------

Write-ProjectFile 'resources/views/layouts/partials/confirm.blade.php' @'
{{-- Dialog konfirmasi: pakai atribut data-confirm="pesan" pada form. --}}
<dialog id="confirm-dialog" class="m-auto w-[min(92vw,26rem)] rounded-2xl border border-line p-0 shadow-2xl backdrop:bg-black/40">
    <div class="p-6">
        <h2 class="card-title">Konfirmasi</h2>
        <p id="confirm-message" class="mt-2 text-sm text-muted"></p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" id="confirm-no" class="btn btn-ghost">Batal</button>
            <button type="button" id="confirm-yes" class="btn btn-primary">Ya, lanjutkan</button>
        </div>
    </div>
</dialog>
<script>
    (function () {
        var dialog = document.getElementById('confirm-dialog');
        var pending = null;
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form.dataset.confirm || form.dataset.confirmed) return;
            event.preventDefault();
            pending = form;
            document.getElementById('confirm-message').textContent = form.dataset.confirm;
            dialog.showModal();
        });
        document.getElementById('confirm-no').onclick = function () { dialog.close(); };
        document.getElementById('confirm-yes').onclick = function () {
            dialog.close();
            pending.dataset.confirmed = '1';
            // Memberi tahu form bahwa pengiriman sudah dikonfirmasi (dipakai untuk membersihkan draf quiz).
            pending.dispatchEvent(new Event('confirmed'));
            pending.submit();
        };
    })();
</script>
'@

Write-ProjectFile 'resources/views/assessment/student/take.blade.php' @'
@extends('layouts.app')

@section('title', $quiz->title)
@section('subtitle', $questions->count().' soal')

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="sticky top-16 z-10 mb-4 flex items-center justify-between rounded-xl border border-line bg-white px-5 py-3 shadow-sm">
            <p class="text-sm text-muted">Terjawab <b id="answered" class="text-ink">0</b> / {{ $questions->count() }}</p>
            <p class="text-sm text-muted">Sisa waktu <b id="timer" class="ml-1 text-xl text-ink">--:--</b></p>
        </div>

        @if ($quiz->description)
            <div class="notice notice-warning whitespace-pre-line">{{ $quiz->description }}</div>
        @endif

        <form id="quiz-form" method="POST" action="{{ route('student.quizzes.submit', $quiz) }}"
              data-confirm="Kirim jawaban sekarang? Jawaban tidak bisa diubah setelah dikirim." class="space-y-4">
            @csrf

            @foreach ($questions as $number => $question)
                <div class="card question">
                    <p class="font-semibold whitespace-pre-line">{{ $number + 1 }}. {{ $question->question_text }}</p>
                    @if ($question->type === 'essay')
                        <textarea name="essays[{{ $question->id }}]" rows="5" maxlength="5000" class="input mt-3" placeholder="Tulis jawabanmu"></textarea>
                    @else
                        <div class="mt-3 space-y-2">
                            @foreach ($question->options as $i => $option)
                                <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line px-3.5 py-2.5 text-sm has-checked:border-brand has-checked:bg-brand-soft">
                                    <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option->id }}" class="mt-0.5 h-4 w-4 accent-brand">
                                    <span><b>{{ ['A', 'B', 'C', 'D'][$i] ?? '' }}.</b> {{ $option->option_text }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach

            <button type="submit" class="btn btn-primary w-full">Kirim Jawaban</button>
        </form>
    </div>

    <script>
        (function () {
            var remaining = {{ (int) $remaining }};
            var label = document.getElementById('timer');
            var form = document.getElementById('quiz-form');
            var key = 'quiz-{{ $quiz->id }}-{{ auth()->id() }}';
            var draft = {};

            function clearDraft() {
                try { localStorage.removeItem(key); } catch (e) {}
            }

            // Jawaban disimpan di browser supaya tidak hilang kalau halaman termuat ulang.
            try { draft = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) {}
            form.querySelectorAll('input[type=radio], textarea').forEach(function (el) {
                if (draft[el.name] === undefined) return;
                if (el.type === 'radio') el.checked = el.value === draft[el.name];
                else el.value = draft[el.name];
            });

            function count() {
                var n = 0;
                form.querySelectorAll('.question').forEach(function (q) {
                    var text = q.querySelector('textarea');
                    if (text ? text.value.trim() : q.querySelector('input:checked')) n++;
                });
                document.getElementById('answered').textContent = n;
            }

            form.addEventListener('input', function (event) {
                draft[event.target.name] = event.target.value;
                try { localStorage.setItem(key, JSON.stringify(draft)); } catch (e) {}
                count();
            });
            count();

            // Draf dihapus begitu pengiriman dikonfirmasi (dialog konfirmasi memicu event ini).
            form.addEventListener('confirmed', clearDraft);

            function tick() {
                if (remaining <= 0) {
                    label.textContent = '0:00';
                    clearDraft();
                    form.submit();
                    return;
                }
                var minutes = Math.floor(remaining / 60);
                var seconds = remaining % 60;
                label.textContent = minutes + ':' + (seconds < 10 ? '0' : '') + seconds;
                remaining--;
                setTimeout(tick, 1000);
            }
            tick();
        })();
    </script>
@endsection
'@

Write-ProjectFile 'resources/views/assessment/student/result.blade.php' @'
@extends('layouts.app')

@section('title', 'Hasil Quiz')
@section('subtitle', $quiz->title)

@section('content')
    <div class="card mx-auto max-w-lg text-center">
        <p class="stat-label">Nilai kamu</p>
        @if ($attempt->score === null)
            <p class="my-3 text-xl font-bold">Menunggu guru memeriksa essay</p>
        @else
            <p class="my-3 text-6xl font-extrabold tracking-tight text-brand">{{ number_format((float) $attempt->score, 2) }}</p>
        @endif
        @if ($choiceTotal > 0)
            <p class="text-sm">Pilihan ganda: {{ $correct }} benar dari {{ $choiceTotal }} soal</p>
        @endif
        <p class="hint">Dikirim {{ $attempt->submitted_at->format('d M Y H:i') }}</p>
        <a href="{{ route('student.quizzes.index') }}" class="btn btn-ghost mt-5">Kembali ke daftar quiz</a>
    </div>
@endsection

@push('scripts')
    <script>
        // Hapus draf jawaban yang tersimpan di browser (quiz sudah terkirim).
        try { localStorage.removeItem('quiz-{{ $quiz->id }}-{{ auth()->id() }}'); } catch (e) {}
    </script>
@endpush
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

- **Admin**: pengguna (import guru dan siswa dari daftar "Nama, email"), mapel, tahun ajaran, kelas, penempatan siswa, penugasan guru, tutup semester, kenaikan kelas.
- **Guru**: materi (berkas atau YouTube), tugas, quiz (pilihan ganda dan essay), bobot nilai, rekap nilai dengan UTS/UAS.
- **Siswa**: materi, tugas, quiz (sekali kerja, ada timer), nilai per periode.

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
# TES
# ---------------------------------------------------------------------------

Write-ProjectFile 'tests/Feature/MaterialPrivateTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\TeachingAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialPrivateTest extends TestCase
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

    public function test_materi_seeder_tersimpan_di_disk_privat(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        Storage::disk('local')->assertExists($material->file_path);
        Storage::disk('public')->assertMissing($material->file_path);
        $this->assertTrue($material->file_exists);
    }

    public function test_guru_mengunggah_materi_ke_disk_privat(): void
    {
        $guru = $this->user('guru@sekolah.test');
        $ta = TeachingAssignment::where('teacher_id', $guru->id)->current()->firstOrFail();

        $this->actingAs($guru)->post(route('teacher.materials.store'), [
            'teaching_assignment_id' => $ta->id,
            'material_type' => 'file',
            'title' => 'Ringkasan Baru',
            'meeting_number' => 3,
            'file' => UploadedFile::fake()->create('ringkasan.pdf', 50, 'application/pdf'),
        ])->assertRedirect();

        $material = Material::where('title', 'Ringkasan Baru')->firstOrFail();

        Storage::disk('local')->assertExists($material->file_path);
        Storage::disk('public')->assertMissing($material->file_path);
    }

    public function test_siswa_sekelas_dan_guru_pemilik_bisa_mengunduh(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        $this->actingAs($this->user('siswa@sekolah.test'))
            ->get(route('materials.download', $material))->assertOk();

        $this->actingAs($this->user('guru@sekolah.test'))
            ->get(route('teacher.materials.download', $material))->assertOk();
    }

    public function test_orang_luar_tidak_bisa_mengunduh(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        $luar = User::create(['name' => 'Siswa Luar', 'email' => 'luar@sekolah.test', 'role' => 'siswa', 'is_active' => true, 'password' => 'rahasia123']);
        $guruLain = User::create(['name' => 'Guru Lain', 'email' => 'lain@sekolah.test', 'role' => 'guru', 'is_active' => true, 'password' => 'rahasia123']);

        $this->actingAs($luar)->get(route('materials.download', $material))->assertForbidden();
        $this->actingAs($guruLain)->get(route('teacher.materials.download', $material))->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login_saat_mengunduh(): void
    {
        $material = Material::where('material_type', 'file')->orderBy('id')->firstOrFail();

        $this->get(route('materials.download', $material))->assertRedirect('/login');
        $this->get(route('teacher.materials.download', $material))->assertRedirect('/login');
    }

    public function test_command_memindahkan_berkas_lama_dan_aman_diulang(): void
    {
        $ta = TeachingAssignment::firstOrFail();
        $path = 'materials/' . $ta->id . '/lama.txt';
        Storage::disk('public')->put($path, 'isi lama');

        Material::create([
            'teaching_assignment_id' => $ta->id,
            'title' => 'Materi Lama',
            'meeting_number' => 9,
            'material_type' => 'file',
            'file_path' => $path,
            'file_name' => 'lama.txt',
            'file_size' => 1,
        ]);

        $this->artisan('materials:move-to-private')->assertSuccessful();

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('isi lama', Storage::disk('local')->get($path));

        $this->artisan('materials:move-to-private')->assertSuccessful();
        Storage::disk('local')->assertExists($path);
    }
}
'@

Write-ProjectFile 'tests/Feature/GradeFeaturesTest.php' @'
<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\GradingWeight;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\GradeCalculator;
use App\Support\Gradebook;
use App\Support\QuizFinalizer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GradeFeaturesTest extends TestCase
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

    private function guru(): User
    {
        return User::where('email', 'guru@sekolah.test')->firstOrFail();
    }

    private function siswa(): User
    {
        return User::where('email', 'siswa@sekolah.test')->firstOrFail();
    }

    private function taSatu(): TeachingAssignment
    {
        return TeachingAssignment::where('teacher_id', $this->guru()->id)->orderBy('id')->firstOrFail();
    }

    private function quizEssay(): array
    {
        $quiz = Quiz::create([
            'teaching_assignment_id' => $this->taSatu()->id,
            'title' => 'Quiz essay',
            'start_at' => now()->subDay(),
            'end_at' => now()->addDay(),
            'duration_minutes' => 30,
            'is_published' => true,
        ]);
        $question = $quiz->questions()->create(['question_text' => 'Jelaskan konsep ini.', 'type' => 'essay', 'sort_order' => 1]);

        return [$quiz, $question];
    }

    // B7

    public function test_bobot_total_harus_tepat_100_dan_flag_tersimpan(): void
    {
        $ta = $this->taSatu();
        $url = route('teacher.weights.update', $ta->id);

        $this->actingAs($this->guru())
            ->put($url, ['assignment_weight' => 20, 'quiz_weight' => 20, 'uts_weight' => 30, 'uas_weight' => 20])
            ->assertSessionHasErrors('weight');

        $this->actingAs($this->guru())
            ->put($url, ['assignment_weight' => 20, 'quiz_weight' => 20, 'uts_weight' => 30, 'uas_weight' => 30, 'count_missing_as_zero' => 1])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('grading_weights', [
            'teaching_assignment_id' => $ta->id,
            'uas_weight' => 30,
            'count_missing_as_zero' => 1,
        ]);
    }

    public function test_bobot_periode_arsip_tidak_bisa_diubah(): void
    {
        $ta = $this->taSatu();
        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);

        $this->actingAs($this->guru())
            ->put(route('teacher.weights.update', $ta->id), ['assignment_weight' => 25, 'quiz_weight' => 25, 'uts_weight' => 25, 'uas_weight' => 25])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('grading_weights', ['teaching_assignment_id' => $ta->id, 'assignment_weight' => 40]);
    }

    // B8

    public function test_nilai_akhir_ditandai_belum_lengkap(): void
    {
        $bobot = GradeCalculator::DEFAULTS;

        $sebagian = GradeCalculator::summary(['assignment' => 80.0, 'quiz' => null, 'uts' => null, 'uas' => null], $bobot);
        $this->assertEquals(80.0, $sebagian['final']);
        $this->assertFalse($sebagian['complete']);

        $penuh = GradeCalculator::summary(['assignment' => 80.0, 'quiz' => 90.0, 'uts' => 70.0, 'uas' => 60.0], $bobot);
        $this->assertEquals(73.0, $penuh['final']);
        $this->assertTrue($penuh['complete']);

        $this->assertNull(GradeCalculator::finalScore(['assignment' => null, 'quiz' => null, 'uts' => null, 'uas' => null], $bobot));
    }

    public function test_tugas_dan_quiz_tidak_dikerjakan_dihitung_nol_bila_diaktifkan(): void
    {
        $ta = $this->taSatu();
        $budi = User::where('email', 'budi@sekolah.test')->firstOrFail();
        $siswa = $this->siswa();

        Assignment::create([
            'teaching_assignment_id' => $ta->id, 'title' => 'Tugas lewat', 'instructions' => 'x',
            'deadline_at' => now()->subDay(), 'is_published' => true,
        ]);
        Quiz::create([
            'teaching_assignment_id' => $ta->id, 'title' => 'Quiz tutup',
            'start_at' => now()->subDays(3), 'end_at' => now()->subDay(),
            'duration_minutes' => 30, 'is_published' => true,
        ]);

        $row = fn (User $u) => Gradebook::forAssignment($ta->id)['rows']->firstWhere('id', $u->id);

        // Tanpa opsi: yang tidak dikerjakan diabaikan.
        $this->assertNull($row($budi)['scores']['assignment']);
        $this->assertNull($row($budi)['scores']['quiz']);
        $this->assertEquals(85.0, $row($siswa)['scores']['assignment']);

        GradingWeight::where('teaching_assignment_id', $ta->id)->update(['count_missing_as_zero' => true]);

        $this->assertEquals(0.0, $row($budi)['scores']['assignment']);
        $this->assertEquals(0.0, $row($budi)['scores']['quiz']);
        $this->assertEquals(42.5, $row($siswa)['scores']['assignment']);
    }

    public function test_badge_belum_lengkap_tampil_di_rekap_dan_nilai_siswa(): void
    {
        $this->actingAs($this->siswa())->get(route('student.grades.index'))
            ->assertOk()->assertSee('Belum lengkap');

        $this->actingAs($this->guru())->get(route('teacher.recap.index'))
            ->assertOk()->assertSee('Belum lengkap');
    }

    // B6

    public function test_guru_bisa_menyimpan_saat_semua_essay_dikosongkan_siswa(): void
    {
        [$quiz] = $this->quizEssay();
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $this->siswa()->id, 'started_at' => now()]);
        QuizFinalizer::finalize($attempt, $quiz, [], []);

        $this->actingAs($this->guru())
            ->put(route('teacher.quizzes.grade', [$quiz, $attempt]), [])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('teacher.quizzes.results', $quiz));

        $this->assertEquals(0.0, (float) $attempt->fresh()->score);
    }

    public function test_essay_yang_dijawab_wajib_dinilai(): void
    {
        [$quiz, $question] = $this->quizEssay();
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $this->siswa()->id, 'started_at' => now()]);
        QuizFinalizer::finalize($attempt, $quiz, [], [$question->id => 'Jawaban saya']);

        $this->assertNull($attempt->fresh()->score);

        $this->actingAs($this->guru())
            ->put(route('teacher.quizzes.grade', [$quiz, $attempt]), [])
            ->assertSessionHasErrors('scores');

        $answerId = QuizAnswer::where('quiz_attempt_id', $attempt->id)->value('id');

        $this->actingAs($this->guru())
            ->put(route('teacher.quizzes.grade', [$quiz, $attempt]), ['scores' => [$answerId => 80]])
            ->assertSessionHasNoErrors();

        $this->assertEquals(80.0, (float) $attempt->fresh()->score);
    }

    // B9

    public function test_penugasan_ganda_ditolak_database(): void
    {
        $ta = TeachingAssignment::firstOrFail();

        $this->expectException(QueryException::class);

        TeachingAssignment::create([
            'teacher_id' => $ta->teacher_id,
            'class_id' => $ta->class_id,
            'subject_id' => $ta->subject_id,
            'semester' => $ta->semester,
        ]);
    }

    // B10

    public function test_quiz_periode_arsip_tidak_bisa_diubah_tapi_hasilnya_bisa_dilihat(): void
    {
        $quiz = Quiz::firstOrFail();
        $questionsBefore = $quiz->questions()->count();

        AcademicYear::where('is_active', true)->update(['active_semester' => 2]);
        $guru = $this->guru();
        $hasil = route('teacher.quizzes.results', $quiz);

        $this->actingAs($guru)->get(route('teacher.quizzes.edit', $quiz))
            ->assertRedirect($hasil)->assertSessionHas('error');

        $this->actingAs($guru)->put(route('teacher.quizzes.update', $quiz), ['title' => 'Diubah'])
            ->assertRedirect($hasil)->assertSessionHas('error');

        $this->actingAs($guru)->delete(route('teacher.quizzes.destroy', $quiz))
            ->assertRedirect($hasil);

        $this->actingAs($guru)->post(route('teacher.quizzes.questions.store', $quiz), ['question_text' => 'Baru'])
            ->assertRedirect($hasil);

        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id, 'title' => $quiz->title]);
        $this->assertSame($questionsBefore, $quiz->questions()->count());

        $this->actingAs($guru)->get($hasil)->assertOk();
    }

    // B11

    public function test_halaman_hasil_menghapus_draf_jawaban_di_browser(): void
    {
        $quiz = Quiz::firstOrFail();
        $siswa = $this->siswa();
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $siswa->id, 'started_at' => now()]);
        QuizFinalizer::finalize($attempt, $quiz, [], []);

        $this->actingAs($siswa)->get(route('student.quizzes.result', $quiz))
            ->assertOk()
            ->assertSee('localStorage.removeItem', false);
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
    Write-Host 'Fase ini menjalankan 2 migration baru (unique index penugasan + kolom bobot).' -ForegroundColor Yellow
    $answer = Read-Host 'Sudah backup database? Ketik Y untuk lanjut migrate'
    if ($answer -notin @('y', 'Y')) {
        throw 'Dihentikan sebelum migrate. File sudah tertulis; backup database lalu jalankan: php artisan migrate --force'
    }
}

Invoke-Step 'php artisan migrate --force' { php artisan migrate --force }
Invoke-Step 'php artisan materials:move-to-private' { php artisan materials:move-to-private }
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
Write-Host '=== FASE 1b SELESAI ===' -ForegroundColor Green
if (Test-Path -LiteralPath $backupRoot) { Write-Host "Backup file lama: $backupRoot" }
Write-Host ''
Write-Host 'CATATAN:' -ForegroundColor Yellow
Write-Host '  - .env tidak disentuh. Pastikan APP_LOCALE=id sudah terpasang (sudah dari FASE 1a).'
Write-Host '  - Materi lama sudah dipindah ke storage/app/private. Folder storage/app/public/materials boleh dibiarkan kosong.'
Write-Host '  - Bila migrate gagal karena penugasan ganda, bersihkan lewat menu Penugasan Guru lalu jalankan: php artisan migrate --force'