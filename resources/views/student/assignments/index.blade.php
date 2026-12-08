@extends('layouts.app')

@section('title', 'Tugas')
@section('subtitle', 'Daftar tugas dari guru untuk kelasmu.')

@section('content')
    @include('assessment._alerts')

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        @forelse ($tasks as $task)
            @php
                $sub = $subs->get($task->id);
                $late = ! $sub && now()->gt($task->deadline_at);
            @endphp
            <div class="border-b border-[#e6e9f4] last:border-0 py-4 flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <div class="font-extrabold">{{ $task->title }}</div>
                    <div class="text-[13px] text-[#6b7394] font-bold">{{ $labels[$task->teaching_assignment_id] ?? '-' }}</div>
                    <div class="text-[13px] text-[#6b7394]">Batas: {{ $task->deadline_at->format('d M Y H:i') }}</div>
                </div>
                <div class="flex items-center gap-2">
                    @if ($sub && $sub->graded_at)
                        <span class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg">Nilai: {{ number_format((float) $sub->score, 2) }}</span>
                    @elseif ($sub)
                        <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg">Sudah dikumpulkan</span>
                    @elseif ($late)
                        <span class="bg-[#ffe3e4] text-[#e5383b] font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg">Terlambat</span>
                    @else
                        <span class="bg-[#fff3cd] text-[#7a5600] font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg">Belum dikumpulkan</span>
                    @endif
                    <a href="{{ route('student.assignments.show', $task) }}" class="rounded-[14px] px-4 py-2 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff]">Buka</a>
                </div>
            </div>
        @empty
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada tugas untuk kelasmu.</p>
        @endforelse
    </div>
@endsection
