@extends('assessment.layout')

@section('title', 'Hasil Ujian')

@section('assessment_content')
    @include('assessment._alerts')

    <a href="{{ route('student.quizzes.index') }}" class="text-sm text-blue-600">&larr; Kembali ke daftar ujian</a>
    <h1 class="my-4 text-2xl font-semibold">Hasil: {{ $quiz->title }}</h1>

    <div class="rounded border bg-white p-6 text-center">
        <p class="text-sm text-gray-600">Nilai kamu</p>
        <p class="my-2 text-5xl font-bold">{{ number_format((float) $attempt->score, 2) }}</p>
        <p class="text-gray-700">{{ $correct }} benar dari {{ $total }} soal</p>
        <p class="mt-3 text-xs text-gray-500">Dikirim {{ $attempt->submitted_at->format('d M Y H:i') }}</p>
    </div>
@endsection