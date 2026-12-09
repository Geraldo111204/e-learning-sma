@extends('layouts.app')

@section('title', 'Buat Quiz')
@section('subtitle', 'Langkah 1 dari 2: atur jadwal, lalu tambahkan soal.')

@section('content')
    <div class="max-w-3xl">
        <a href="{{ route('teacher.quizzes.index') }}" class="btn btn-ghost btn-sm mb-4">&larr; Daftar quiz</a>
        @include('assessment.quizzes._form', [
            'action' => route('teacher.quizzes.store'),
            'method' => 'POST',
            'submitLabel' => 'Simpan dan tambah soal',
        ])
    </div>
@endsection
