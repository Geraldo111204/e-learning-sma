@extends('layouts.app')

@section('title', 'Quiz')
@section('subtitle', 'Buat quiz, atur soal, dan lihat hasil pengerjaan siswa.')

@section('content')
    @include('assessment._alerts')

    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="badge badge-primary">{{ $quizzes->count() }} quiz</span>
            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('teacher.weights.index') }}"
                   class="btn btn-soft btn-sm">Bobot Nilai</a>
                <a href="{{ route('teacher.quizzes.create') }}"
                   class="btn btn-primary">+ Buat Quiz</a>
            </div>
        </div>

        @forelse ($quizzes as $quiz)
            <div class="list-row">
                <div>
                    <div class="font-bold">{{ $quiz->title }}</div>
                    <div class="text-[13px] text-muted font-bold">{{ $labels[$quiz->teaching_assignment_id] ?? '-' }}</div>
                    <div class="text-[13px] text-muted">
                        {{ $quiz->start_at->format('d M Y H:i') }} s/d {{ $quiz->end_at->format('d M Y H:i') }}
                        | {{ $quiz->duration_minutes }} menit | {{ $quiz->questions_count }} soal
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-bold text-[12px] px-2.5 py-0.5 rounded-lg {{ $quiz->is_published ? 'bg-[#dcf8ee] text-[#05694c]' : 'bg-[#f4f6fb] text-muted' }}">{{ $quiz->is_published ? 'Dipublikasikan' : 'Draf' }}</span>
                    <a href="{{ route('teacher.quizzes.edit', $quiz) }}" class="btn btn-soft btn-sm">Kelola</a>
                    <a href="{{ route('teacher.quizzes.results', $quiz) }}" class="btn btn-soft btn-sm">Hasil</a>
                    <form method="POST" action="{{ route('teacher.quizzes.destroy', $quiz) }}" data-confirm="Hapus quiz ini beserta semua soalnya?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="empty">Belum ada quiz. Klik "Buat Quiz" untuk memulai.</p>
        @endforelse
    </div>
@endsection