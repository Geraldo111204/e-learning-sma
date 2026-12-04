@extends('assessment.layout')

@section('title', 'Kelola Ujian')

@section('assessment_content')
    @include('assessment._alerts')

    <a href="{{ route('teacher.quizzes.index') }}" class="text-sm text-blue-600">&larr; Kembali ke daftar ujian</a>
    <h1 class="my-4 text-2xl font-semibold">Kelola Ujian</h1>

    @include('assessment.quizzes._form', [
        'action' => route('teacher.quizzes.update', $quiz),
        'method' => 'PUT',
        'submitLabel' => 'Simpan Perubahan',
    ])

    <h2 class="mb-3 mt-8 text-xl font-semibold">Soal ({{ $questions->count() }})</h2>

    @forelse ($questions as $number => $question)
        <div class="mb-3 rounded border bg-white p-4">
            <p class="font-medium">{{ $number + 1 }}. {{ $question->question_text }}</p>
            <ul class="mt-2 space-y-1 text-sm">
                @foreach ($question->options as $i => $option)
                    <li class="{{ $option->is_correct ? 'font-semibold text-green-700' : '' }}">
                        {{ ['A', 'B', 'C', 'D', 'E'][$i] ?? '' }}. {{ $option->option_text }}{{ $option->is_correct ? ' (jawaban benar)' : '' }}
                    </li>
                @endforeach
            </ul>
            <div class="mt-3 flex gap-2">
                <a href="{{ route('teacher.quizzes.questions.edit', [$quiz, $question]) }}" class="rounded border px-3 py-1 text-sm">Ubah</a>
                <form method="POST" action="{{ route('teacher.quizzes.questions.destroy', [$quiz, $question]) }}"
                      onsubmit="return confirm('Hapus soal ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded border border-red-300 px-3 py-1 text-sm text-red-700">Hapus</button>
                </form>
            </div>
        </div>
    @empty
        <p class="mb-3 text-gray-600">Belum ada soal.</p>
    @endforelse

    <h2 class="mb-3 mt-8 text-xl font-semibold">Tambah Soal</h2>
    @include('assessment.questions._form', [
        'action' => route('teacher.quizzes.questions.store', $quiz),
        'method' => 'POST',
        'question' => null,
        'submitLabel' => 'Tambah Soal',
    ])
@endsection