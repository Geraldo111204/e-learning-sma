@extends('layouts.app')

@section('title', 'Semester')
@section('subtitle', 'Tutup semester untuk memulai semester berikutnya tanpa menghapus nilai.')

@section('content')
    @if (session('success'))
        <div class="mb-4 rounded-[14px] bg-[#dcf8ee] px-4 py-3 font-bold text-[#05694c]">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-[14px] bg-[#ffe3e4] px-4 py-3 font-bold text-[#e5383b]">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-[14px] bg-[#ffe3e4] px-4 py-3 font-bold text-[#e5383b]">{{ $errors->first() }}</div>
    @endif

    @if (! $year)
        <x-ui.card>
            <x-ui.empty>Belum ada tahun ajaran aktif. Aktifkan satu tahun ajaran dulu di menu Tahun Ajaran.</x-ui.empty>
        </x-ui.card>
    @else
        <x-ui.card class="mb-4">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <h2 class="text-lg font-extrabold">Tahun ajaran {{ $year->name }}</h2>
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
                        <div class="text-2xl font-extrabold text-[#5b4fe0]">{{ $stats[$key] ?? 0 }}</div>
                        <div class="text-[13px] font-bold text-[#6b7394]">{{ $label }}</div>
                    </div>
                @endforeach
            </div>
        </x-ui.card>

        @if ($year->active_semester === 1)
            <x-ui.card>
                <h2 class="mb-2 text-lg font-extrabold">Tutup Semester Ganjil</h2>

                @if (($stats['ungraded'] ?? 0) > 0)
                    <p class="mb-3 rounded-[12px] bg-[#fff1d6] px-3 py-2.5 text-[13px] font-bold text-[#8a5a00]">
                        Masih ada {{ $stats['ungraded'] }} pengumpulan tugas yang belum dinilai. Sebaiknya guru menyelesaikannya dulu.
                    </p>
                @endif

                <ul class="mb-4 list-disc space-y-1 pl-5 text-sm text-[#6b7394]">
                    <li>Semester genap dimulai, semua penugasan guru disalin beserta bobot nilainya.</li>
                    <li>Materi, tugas, dan quiz di semester genap mulai kosong.</li>
                    <li>Nilai, quiz, dan tugas semester ganjil <strong>tidak dihapus</strong>.</li>
                    <li>Tindakan ini tidak bisa dibatalkan dari aplikasi.</li>
                </ul>

                <form method="POST" action="{{ route('admin.semester.close') }}" class="space-y-4" onsubmit="return confirm('Tutup semester ganjil sekarang?')">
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
                <h2 class="mb-2 text-lg font-extrabold">Semester Genap sedang berjalan</h2>
                <p class="text-sm text-[#6b7394]">
                    Pada akhir semester genap, tahun ajaran diakhiri lewat Kenaikan Kelas: siswa naik tingkat, kelas XII lulus,
                    dan tahun ajaran baru dibuka. Fitur ini menyusul di langkah berikutnya.
                </p>
            </x-ui.card>
        @endif
    @endif
@endsection