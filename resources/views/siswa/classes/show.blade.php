@extends('layouts.app')

@section('title', 'Kelas ' . $classroom->name)
@section('subtitle', 'Tahun ajaran ' . $classroom->academicYear->name)

@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="card self-start">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold">Mata pelajaran</h3>
                <a href="{{ route('siswa.classes.index') }}"
                   class="btn btn-ghost">Kembali</a>
            </div>

            @if ($assignments->isEmpty())
                <p class="empty">Belum ada mata pelajaran di kelas ini.</p>
            @else
                <table class="table">
                    <tbody>
                        @foreach ($assignments as $assignment)
                            <tr>
                                <td>
                                    <span class="badge badge-primary">{{ $assignment->subject->code }}</span>
                                    <span class="ml-1 font-bold">{{ $assignment->subject->name }}</span>
                                </td>
                                <td class="text-right text-muted">{{ $assignment->teacher->name }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="card">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold">Teman sekelas</h3>
                <span class="badge badge-primary">{{ $classmates->count() }} siswa</span>
            </div>
            <ul class="divide-y divide-line">
                @foreach ($classmates as $mate)
                    <li class="py-2.5 font-bold">
                        {{ $mate->name }}
                        @if ($mate->id === $studentId)
                            <span class="badge badge-success ml-1">Kamu</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endsection