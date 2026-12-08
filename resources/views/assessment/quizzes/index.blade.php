@extends('layouts.app')

@section('title', 'Quiz')
@section('subtitle', 'Buat quiz, atur soal, dan lihat hasil pengerjaan siswa.')

@section('content')
    @include('assessment._alerts')

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $quizzes->count() }} quiz</span>
            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('teacher.weights.index') }}"
                   class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2.5 rounded-[14px]">Bobot Nilai</a>
                <a href="{{ route('teacher.quizzes.create') }}"
                   class="rounded-[14px] px-4 py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">+ Buat Quiz</a>
            </div>
        </div>

        @forelse ($quizzes as $quiz)
            <div class="border-b border-[#e6e9f4] last:border-0 py-4 flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <div class="font-extrabold">{{ $quiz->title }}</div>
                    <div class="text-[13px] text-[#6b7394] font-bold">{{ $labels[$quiz->teaching_assignment_id] ?? '-' }}</div>
                    <div class="text-[13px] text-[#6b7394]">
                        {{ $quiz->start_at->format('d M Y H:i') }} s/d {{ $quiz->end_at->format('d M Y H:i') }}
                        | {{ $quiz->duration_minutes }} menit | {{ $quiz->questions_count }} soal
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg {{ $quiz->is_published ? 'bg-[#dcf8ee] text-[#05694c]' : 'bg-[#f4f6fb] text-[#6b7394]' }}">{{ $quiz->is_published ? 'Dipublikasikan' : 'Draf' }}</span>
                    <a href="{{ route('teacher.quizzes.edit', $quiz) }}" class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Kelola</a>
                    <a href="{{ route('teacher.quizzes.results', $quiz) }}" class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Hasil</a>
                    <form method="POST" action="{{ route('teacher.quizzes.destroy', $quiz) }}" onsubmit="return confirm('Hapus quiz ini beserta semua soalnya?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="bg-[#ffe3e4] text-[#e5383b] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px] cursor-pointer">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada quiz. Klik "Buat Quiz" untuk memulai.</p>
        @endforelse
    </div>
@endsection