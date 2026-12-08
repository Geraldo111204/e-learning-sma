@extends('layouts.app')

@section('title', 'Tugas')
@section('subtitle', 'Buat tugas, pantau pengumpulan, dan beri nilai.')

@section('content')
    @include('assessment._alerts')

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $tasks->count() }} tugas</span>
            <a href="{{ route('teacher.assignments.create') }}"
               class="rounded-[14px] px-4 py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">+ Buat Tugas</a>
        </div>

        @forelse ($tasks as $task)
            <div class="border-b border-[#e6e9f4] last:border-0 py-4 flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <div class="font-extrabold">{{ $task->title }}</div>
                    <div class="text-[13px] text-[#6b7394] font-bold">{{ $labels[$task->teaching_assignment_id] ?? '-' }}</div>
                    <div class="text-[13px] text-[#6b7394]">
                        Batas: {{ $task->deadline_at->format('d M Y H:i') }}
                        | Terkumpul {{ $task->submissions_count }} / {{ $sizes[$task->teaching_assignment_id] ?? 0 }}
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg {{ $task->is_published ? 'bg-[#dcf8ee] text-[#05694c]' : 'bg-[#f4f6fb] text-[#6b7394]' }}">{{ $task->is_published ? 'Dipublikasikan' : 'Draf' }}</span>
                    <a href="{{ route('teacher.assignments.show', $task) }}" class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Pengumpulan</a>
                    <a href="{{ route('teacher.assignments.edit', $task) }}" class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Ubah</a>
                    <form method="POST" action="{{ route('teacher.assignments.destroy', $task) }}" onsubmit="return confirm('Hapus tugas ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="bg-[#ffe3e4] text-[#e5383b] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px] cursor-pointer">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada tugas. Klik "Buat Tugas" untuk memulai.</p>
        @endforelse
    </div>
@endsection
