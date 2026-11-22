@extends('assessment.layout')

@section('title', 'Ubah Soal')

@section('assessment_content')
    @include('assessment._alerts')

    <a href="{{ route('teacher.quizzes.edit', $quiz) }}" class="text-sm text-blue-600">&larr; Kembali ke ujian</a>
    <h1 class="my-4 text-2xl font-semibold">Ubah Soal</h1>

    @include('assessment.questions._form', [
        'action' => route('teacher.quizzes.questions.update', [$quiz, $question]),
        'method' => 'PUT',
        'submitLabel' => 'Simpan Soal',
    ])
@endsection