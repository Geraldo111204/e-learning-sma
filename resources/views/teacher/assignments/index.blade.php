@extends('layouts.app')

@section('title', 'Tugas')
@section('subtitle', 'Buat tugas, pantau pengumpulan, dan beri nilai.')

@section('content')
    @include('assessment._alerts')

    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="badge badge-primary">{{ $tasks->count() }} tugas</span>
            <a href="{{ route('teacher.assignments.create') }}"
               class="btn btn-primary">+ Buat Tugas</a>
        </div>

        @forelse ($tasks as $task)
            <div class="list-row">
                <div>
                    <div class="font-bold">{{ $task->title }}</div>
                    <div class="text-[13px] text-muted font-bold">{{ $labels[$task->teaching_assignment_id] ?? '-' }}</div>
                    <div class="text-[13px] text-muted">
                        Batas: {{ $task->deadline_at->format('d M Y H:i') }}
                        | Terkumpul {{ $task->submissions_count }} / {{ $sizes[$task->teaching_assignment_id] ?? 0 }}
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-bold text-[12px] px-2.5 py-0.5 rounded-lg {{ $task->is_published ? 'bg-[#dcf8ee] text-[#05694c]' : 'bg-[#f4f6fb] text-muted' }}">{{ $task->is_published ? 'Dipublikasikan' : 'Draf' }}</span>
                    <a href="{{ route('teacher.assignments.show', $task) }}" class="btn btn-soft btn-sm">Pengumpulan</a>
                    <a href="{{ route('teacher.assignments.edit', $task) }}" class="btn btn-soft btn-sm">Ubah</a>
                    <form method="POST" action="{{ route('teacher.assignments.destroy', $task) }}" data-confirm="Hapus tugas ini?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="empty">Belum ada tugas. Klik "Buat Tugas" untuk memulai.</p>
        @endforelse
    </div>
@endsection
