@extends('assessment.layout')

@section('title', 'Daftar Ujian')

@section('assessment_content')
    @include('assessment._alerts')

    <div class="mb-4 flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">Daftar Ujian</h1>
        <div class="flex gap-2">
            <a href="{{ route('teacher.weights.index') }}" class="rounded border px-4 py-2">Bobot Nilai</a>
            <a href="{{ route('teacher.quizzes.create') }}" class="rounded bg-blue-600 px-4 py-2 text-white">Buat Ujian</a>
        </div>
    </div>

    @forelse ($quizzes as $quiz)
        <div class="mb-3 rounded border bg-white p-4">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="font-semibold">{{ $quiz->title }}</h2>
                    <p class="text-sm text-gray-600">{{ $labels[$quiz->teaching_assignment_id] ?? '-' }}</p>
                    <p class="text-sm text-gray-600">
                        {{ $quiz->start_at->format('d M Y H:i') }} s/d {{ $quiz->end_at->format('d M Y H:i') }}
                        | {{ $quiz->duration_minutes }} menit | {{ $quiz->questions_count }} soal
                    </p>
                </div>
                <span class="rounded px-2 py-1 text-xs {{ $quiz->is_published ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700' }}">
                    {{ $quiz->is_published ? 'Dipublikasikan' : 'Draf' }}
                </span>
            </div>

            <div class="mt-3 flex gap-2">
                <a href="{{ route('teacher.quizzes.edit', $quiz) }}" class="rounded border px-3 py-1 text-sm">Kelola</a>
                <a href="{{ route('teacher.quizzes.results', $quiz) }}" class="rounded border px-3 py-1 text-sm">Hasil</a>
                <form method="POST" action="{{ route('teacher.quizzes.destroy', $quiz) }}"
                      onsubmit="return confirm('Hapus ujian ini beserta semua soalnya?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded border border-red-300 px-3 py-1 text-sm text-red-700">Hapus</button>
                </form>
            </div>
        </div>
    @empty
        <p class="text-gray-600">Belum ada ujian. Klik "Buat Ujian" untuk memulai.</p>
    @endforelse
@endsection