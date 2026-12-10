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
