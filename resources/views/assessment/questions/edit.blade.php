@extends('layouts.app')

@section('title', 'Ubah Soal')
@section('subtitle', $quiz->title)

@section('content')
    <div class="max-w-3xl">
        <a href="{{ route('teacher.quizzes.edit', $quiz) }}" class="btn btn-ghost btn-sm mb-4">&larr; Kembali ke quiz</a>
        @include('assessment.questions._form', [
            'action' => route('teacher.quizzes.questions.update', [$quiz, $question]),
            'method' => 'PUT',
            'submitLabel' => 'Simpan Soal',
        ])
    </div>
@endsection
