@extends('layouts.app')

@section('title', 'Kelola Quiz')
@section('subtitle', $quiz->title)

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('teacher.quizzes.index') }}" class="btn btn-ghost btn-sm">&larr; Daftar quiz</a>
        <div class="flex items-center gap-2">
            <span class="badge {{ $quiz->is_published ? 'badge-success' : 'badge-muted' }}">{{ $quiz->is_published ? 'Dipublikasikan' : 'Draf' }}</span>
            <a href="{{ route('teacher.quizzes.results', $quiz) }}" class="btn btn-soft btn-sm">Lihat hasil</a>
        </div>
    </div>

    @if ($locked)
        <div class="notice notice-warning">Quiz sudah dikerjakan siswa, jadi soalnya terkunci. Jadwal masih bisa diubah.</div>
    @elseif (! $quiz->is_published && $questions->isNotEmpty())
        <div class="notice notice-warning">Quiz masih draf. Centang "Publikasikan" lalu simpan supaya siswa bisa melihatnya.</div>
    @endif

    <div class="grid gap-5 xl:grid-cols-2">
        <div class="self-start">
            @include('assessment.quizzes._form', [
                'action' => route('teacher.quizzes.update', $quiz),
                'method' => 'PUT',
                'submitLabel' => 'Simpan Pengaturan',
            ])
        </div>

        <div class="space-y-4">
            <h2 class="card-title">Soal ({{ $questions->count() }})</h2>
            @forelse ($questions as $number => $question)
                <div class="card !p-5">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-sm font-semibold whitespace-pre-line">{{ $number + 1 }}. {{ $question->question_text }}</p>
                        <span class="badge badge-primary">{{ $question->type === 'essay' ? 'Essay' : 'Pilihan ganda' }}</span>
                    </div>
                    @if ($question->type === 'pg')
                        <ul class="mt-3 space-y-1 text-sm">
                            @foreach ($question->options as $i => $option)
                                <li class="rounded-lg px-3 py-1.5 {{ $option->is_correct ? 'bg-[#e3f8ef] font-semibold text-[#08704f]' : 'text-muted' }}">
                                    {{ ['A', 'B', 'C', 'D'][$i] ?? '' }}. {{ $option->option_text }}{{ $option->is_correct ? ' ✓' : '' }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @unless ($locked)
                        <div class="mt-3 flex gap-2">
                            <a href="{{ route('teacher.quizzes.questions.edit', [$quiz, $question]) }}" class="btn btn-ghost btn-sm">Ubah</a>
                            <form method="POST" action="{{ route('teacher.quizzes.questions.destroy', [$quiz, $question]) }}" data-confirm="Hapus soal nomor {{ $number + 1 }}?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    @endunless
                </div>
            @empty
                <p class="empty">Belum ada soal.</p>
            @endforelse

            @unless ($locked)
                <h2 class="card-title pt-2">Tambah soal</h2>
                @include('assessment.questions._form', [
                    'action' => route('teacher.quizzes.questions.store', $quiz),
                    'method' => 'POST',
                    'question' => null,
                    'submitLabel' => 'Tambah Soal',
                ])
            @endunless
        </div>
    </div>
@endsection
