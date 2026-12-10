@extends('layouts.app')

@section('title', 'Mata Pelajaran')
@section('subtitle', 'Kelola daftar mata pelajaran dan KKM-nya.')

@section('content')
    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="badge badge-primary">{{ $subjects->count() }} mata pelajaran</span>
            <a href="{{ route('admin.subjects.create') }}"
               class="btn btn-primary">+ Tambah</a>
        </div>

        @if ($subjects->isEmpty())
            <p class="empty">Belum ada mata pelajaran.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama</th>
                            <th class="text-right">KKM</th>
                            <th>Penugasan</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subjects as $subject)
                            <tr>
                                <td><span class="badge badge-primary">{{ $subject->code }}</span></td>
                                <td class="font-semibold">{{ $subject->name }}</td>
                                <td class="text-right font-semibold">{{ $subject->kkm }}</td>
                                <td class="text-muted">{{ $subject->teaching_assignments_count }} kelas</td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.subjects.edit', $subject) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.subjects.destroy', $subject) }}"
                                              data-confirm="Hapus mata pelajaran {{ $subject->name }}?">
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
