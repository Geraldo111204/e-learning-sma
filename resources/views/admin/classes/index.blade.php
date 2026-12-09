@extends('layouts.app')

@section('title', 'Kelas')
@section('subtitle', 'Kelola kelas X, XI, dan XII per tahun ajaran.')

@section('content')
    @php $grades = [10 => 'X', 11 => 'XI', 12 => 'XII']; @endphp

    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="badge badge-primary">{{ $classrooms->count() }} kelas</span>
            <a href="{{ route('admin.classes.create') }}"
               class="btn btn-primary">+ Tambah</a>
        </div>

        @if ($classrooms->isEmpty())
            <p class="empty">Belum ada kelas.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kelas</th>
                            <th>Tingkat</th>
                            <th>Tahun ajaran</th>
                            <th>Siswa</th>
                            <th>Penugasan</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($classrooms as $classroom)
                            <tr>
                                <td class="font-semibold">{{ $classroom->name }}</td>
                                <td><span class="badge badge-primary">{{ $grades[$classroom->grade_level] ?? $classroom->grade_level }}</span></td>
                                <td class="text-muted">
                                    {{ $classroom->academicYear->name }}
                                    @if ($classroom->academicYear->is_active)
                                        <span class="badge badge-success ml-1">Aktif</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $classroom->members_count }} siswa</td>
                                <td class="text-muted">{{ $classroom->teaching_assignments_count }} mapel</td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.classes.students.index', $classroom) }}"
                                           class="btn btn-soft btn-sm">Siswa</a>
                                        <a href="{{ route('admin.classes.edit', $classroom) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.classes.destroy', $classroom) }}"
                                              data-confirm="Hapus kelas {{ $classroom->name }}?">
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