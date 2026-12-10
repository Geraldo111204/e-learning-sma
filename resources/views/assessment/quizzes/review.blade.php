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
