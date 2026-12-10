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
