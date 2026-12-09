@extends('layouts.app')

@section('title', 'Penugasan Guru')
@section('subtitle', 'Tentukan guru yang mengajar tiap mata pelajaran di tiap kelas.')

@section('content')
    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <form method="GET" action="{{ route('admin.teaching-assignments.index') }}" class="flex items-center gap-2 flex-wrap">
                <select name="class_id" onchange="this.form.submit()"
                        class="input">
                    <option value="">Semua kelas</option>
                    @foreach ($classes as $classroom)
                        <option value="{{ $classroom->id }}" @selected((string) $classId === (string) $classroom->id)>
                            {{ $classroom->name }} ({{ $classroom->academicYear->name }})
                        </option>
                    @endforeach
                </select>
                <span class="badge badge-primary">{{ $assignments->count() }} penugasan</span>
            </form>
            <a href="{{ route('admin.teaching-assignments.create', $classId ? ['class_id' => $classId] : []) }}"
               class="btn btn-primary">+ Tambah</a>
        </div>

        @if ($assignments->isEmpty())
            <p class="empty">Belum ada penugasan.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kelas</th>
                            <th>Tahun ajaran</th>
                            <th>Mata pelajaran</th>
                            <th>Guru</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($assignments as $assignment)
                            <tr>
                                <td class="font-semibold">{{ $assignment->classroom->name }}</td>
                                <td class="text-muted">{{ $assignment->classroom->academicYear->name }}</td>
                                <td>
                                    <span class="badge badge-primary">{{ $assignment->subject->code }}</span>
                                    <span class="ml-1 font-bold">{{ $assignment->subject->name }}</span>
                                </td>
                                <td>
                                    {{ $assignment->teacher->name }}
                                    @unless ($assignment->teacher->is_active)
                                        <span class="badge badge-muted ml-1">Nonaktif</span>
                                    @endunless
                                </td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.teaching-assignments.edit', $assignment) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.teaching-assignments.destroy', $assignment) }}"
                                              data-confirm="Hapus penugasan {{ $assignment->subject->name }} di {{ $assignment->classroom->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection