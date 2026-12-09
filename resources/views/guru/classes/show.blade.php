@extends('layouts.app')

@section('title', 'Kelas ' . $classroom->name)
@section('subtitle', 'Tahun ajaran ' . $classroom->academicYear->name)

@section('content')
    <div class="grid gap-5 lg:grid-cols-3">
        <div class="card lg:col-span-1 self-start">
            <h3 class="card-title mb-3">Mapel yang kamu ajar</h3>
            <div class="space-y-3">
                @foreach ($mine as $assignment)
                    <div class="rounded-xl border border-line p-4">
                        <div class="font-semibold"><span class="badge badge-primary mr-1">{{ $assignment->subject->code }}</span> {{ $assignment->subject->name }}</div>
                        @if ($classroom->academicYear->is_active)
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <a href="{{ route('teacher.materials.index', ['subject' => $assignment->id]) }}" class="btn btn-soft btn-sm">Materi</a>
                                <a href="{{ route('teacher.assignments.create', ['ta' => $assignment->id]) }}" class="btn btn-soft btn-sm">+ Tugas</a>
                                <a href="{{ route('teacher.quizzes.create', ['ta' => $assignment->id]) }}" class="btn btn-soft btn-sm">+ Quiz</a>
                                <a href="{{ route('teacher.recap.index', ['ta' => $assignment->id]) }}" class="btn btn-soft btn-sm">Nilai</a>
                            </div>
                        @else
                            <p class="hint">Arsip. Nilainya bisa dilihat di Rekap Nilai.</p>
                        @endif
                    </div>
                @endforeach
            </div>
            <a href="{{ route('guru.classes.index') }}" class="btn btn-ghost btn-sm mt-4">&larr; Kembali</a>
        </div>

        <div class="card lg:col-span-2">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold">Daftar siswa</h3>
                <span class="badge badge-primary">{{ $students->count() }} siswa</span>
            </div>

            @if ($students->isEmpty())
                <p class="empty">Belum ada siswa di kelas ini.</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th class="w-12">No</th>
                            <th>Nama</th>
                            <th>Email</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $student)
                            <tr>
                                <td class="text-muted">{{ $loop->iteration }}</td>
                                <td class="font-semibold">{{ $student->name }}</td>
                                <td class="text-muted">{{ $student->email }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection