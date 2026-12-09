@extends('layouts.app')

@section('title', 'Tugas')
@section('subtitle', 'Daftar tugas dari guru untuk kelasmu.')

@section('content')
    @include('assessment._alerts')

    <div class="card">
        @forelse ($tasks as $task)
            @php
                $sub = $subs->get($task->id);
                $late = ! $sub && now()->gt($task->deadline_at);
            @endphp
            <div class="border-b border-line last:border-0 py-4 flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <div class="font-bold">{{ $task->title }}</div>
                    <div class="text-[13px] text-muted font-bold">{{ $labels[$task->teaching_assignment_id] ?? '-' }}</div>
                    <div class="text-[13px] text-muted">Batas: {{ $task->deadline_at->format('d M Y H:i') }}</div>
                </div>
                <div class="flex items-center gap-2">
                    @if ($sub && $sub->graded_at)
                        <span class="badge badge-success">Nilai: {{ number_format((float) $sub->score, 2) }}</span>
                    @elseif ($sub)
                        <span class="badge badge-primary">Sudah dikumpulkan</span>
                    @elseif ($late)
                        <span class="badge badge-danger">Terlambat</span>
                    @else
                        <span class="badge badge-warning">Belum dikumpulkan</span>
                    @endif
                    <a href="{{ route('student.assignments.show', $task) }}" class="btn btn-primary">Buka</a>
                </div>
            </div>
        @empty
            <p class="empty">Belum ada tugas untuk kelasmu.</p>
        @endforelse
    </div>
@endsection
