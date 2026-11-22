@extends('assessment.layout')

@section('title', 'Ujian Saya')

@section('assessment_content')
    @include('assessment._alerts')

    <h1 class="mb-4 text-2xl font-semibold">Ujian Saya</h1>

    @forelse ($rows as $row)
        @php
            $quiz = $row['quiz'];
            $attempt = $row['attempt'];
        @endphp

        <div class="mb-3 rounded border bg-white p-4">
            <h2 class="font-semibold">{{ $quiz->title }}</h2>
            <p class="text-sm text-gray-600">{{ $row['label'] }}</p>
            <p class="text-sm text-gray-600">
                {{ $quiz->start_at->format('d M Y H:i') }} s/d {{ $quiz->end_at->format('d M Y H:i') }}
                | {{ $quiz->duration_minutes }} menit
            </p>

            <div class="mt-3 flex items-center gap-3">
                @if ($row['state'] === 'open')
                    <form method="POST" action="{{ route('student.quizzes.start', $quiz) }}"
                          onsubmit="return confirm('Mulai ujian sekarang? Ujian hanya bisa dikerjakan satu kali dan waktu langsung berjalan.')">
                        @csrf
                        <button type="submit" class="rounded bg-blue-600 px-4 py-2 text-white">Mulai Ujian</button>
                    </form>
                @elseif ($row['state'] === 'in_progress')
                    <a href="{{ route('student.quizzes.take', $quiz) }}" class="rounded bg-yellow-500 px-4 py-2 text-white">Lanjutkan Ujian</a>
                @elseif ($row['state'] === 'done')
                    <a href="{{ route('student.quizzes.result', $quiz) }}" class="rounded border px-4 py-2">Lihat Hasil</a>
                    <span class="text-sm text-gray-700">Nilai: {{ number_format((float) $attempt->score, 2) }}</span>
                @elseif ($row['state'] === 'upcoming')
                    <span class="text-sm text-gray-600">Belum dibuka</span>
                @else
                    <span class="text-sm text-gray-600">Ditutup (tidak dikerjakan)</span>
                @endif
            </div>
        </div>
    @empty
        <p class="text-gray-600">Belum ada ujian untuk kelasmu.</p>
    @endforelse
@endsection