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
