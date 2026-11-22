@extends('assessment.layout')

@section('title', 'Buat Ujian')

@section('assessment_content')
    @include('assessment._alerts')

    <a href="{{ route('teacher.quizzes.index') }}" class="text-sm text-blue-600">&larr; Kembali ke daftar ujian</a>
    <h1 class="my-4 text-2xl font-semibold">Buat Ujian</h1>

    @include('assessment.quizzes._form', [
        'action' => route('teacher.quizzes.store'),
        'method' => 'POST',
        'submitLabel' => 'Simpan dan Lanjut ke Soal',
    ])
@endsection