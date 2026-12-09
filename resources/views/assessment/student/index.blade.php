@extends('layouts.app')

@section('title', 'Quiz Saya')
@section('subtitle', 'Quiz hanya bisa dikerjakan satu kali.')

@section('content')
    <div class="card">
        @forelse ($rows as $row)
            @php
                $quiz = $row['quiz'];
                $attempt = $row['attempt'];
            @endphp
            <div class="list-row">
                <div>
                    <div class="font-semibold">{{ $quiz->title }}</div>
                    <div class="text-[13px] text-muted">{{ $row['label'] }} · {{ $quiz->duration_minutes }} menit</div>
                    <div class="text-[13px] text-muted">{{ $quiz->start_at->format('d M Y H:i') }} s/d {{ $quiz->end_at->format('d M Y H:i') }}</div>
                </div>
                <div class="flex items-center gap-2">
                    @if ($row['state'] === 'open')
                        <form method="POST" action="{{ route('student.quizzes.start', $quiz) }}"
                              data-confirm="Mulai sekarang? Waktu langsung berjalan dan quiz hanya bisa dikerjakan satu kali.">
                            @csrf
                            <button type="submit" class="btn btn-primary">Mulai Quiz</button>
                        </form>
                    @elseif ($row['state'] === 'in_progress')
                        <a href="{{ route('student.quizzes.take', $quiz) }}" class="btn btn-primary">Lanjutkan</a>
                    @elseif ($row['state'] === 'done')
                        <span class="badge {{ $attempt->score === null ? 'badge-warning' : 'badge-success' }}">
                            {{ $attempt->score === null ? 'Menunggu dinilai' : 'Nilai '.number_format((float) $attempt->score, 2) }}
                        </span>
                        <a href="{{ route('student.quizzes.result', $quiz) }}" class="btn btn-ghost btn-sm">Lihat hasil</a>
                    @elseif ($row['state'] === 'upcoming')
                        <span class="badge badge-muted">Belum dibuka</span>
                    @else
                        <span class="badge badge-danger">Ditutup, tidak dikerjakan</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="empty">Belum ada quiz untuk kelasmu.</p>
        @endforelse
    </div>
@endsection
