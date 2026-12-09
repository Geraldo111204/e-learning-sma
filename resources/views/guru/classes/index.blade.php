@extends('layouts.app')

@section('title', 'Kelas Saya')
@section('subtitle', 'Kelas dan mata pelajaran yang kamu ajar.')

@section('content')
    @if ($classes->isEmpty())
        <div class="card">
            <p class="empty">Kamu belum punya penugasan mengajar. Hubungi admin.</p>
        </div>
    @else
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($classes as $classroom)
                <div class="card flex flex-col">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-lg font-bold">{{ $classroom->name }}</h3>
                        <span class="badge badge-primary">{{ $classroom->academicYear->name }}</span>
                    </div>
                    <p class="text-[13px] text-muted font-bold mt-1">{{ $classroom->students_count }} siswa</p>

                    <div class="flex flex-wrap gap-1.5 mt-4 mb-5">
                        @foreach ($classroom->teachingAssignments as $assignment)
                            <span class="badge badge-success">{{ $assignment->subject->name }}</span>
                        @endforeach
                    </div>

                    <a href="{{ route('guru.classes.show', $classroom) }}"
                       class="btn btn-primary mt-auto">Buka kelas</a>
                </div>
            @endforeach
        </div>
    @endif
@endsection