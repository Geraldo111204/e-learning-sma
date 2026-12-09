@extends('layouts.app')

@section('title', 'Tahun Ajaran')
@section('subtitle', 'Hanya satu tahun ajaran yang boleh aktif.')

@section('content')
    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="badge badge-primary">{{ $years->count() }} tahun ajaran</span>
            <a href="{{ route('admin.academic-years.create') }}"
               class="btn btn-primary">+ Tambah</a>
        </div>

        @if ($years->isEmpty())
            <p class="empty">Belum ada tahun ajaran.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tahun ajaran</th>
                            <th>Periode</th>
                            <th>Kelas</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($years as $year)
                            <tr>
                                <td class="font-semibold">{{ $year->name }}</td>
                                <td class="text-muted">{{ $year->start_date->format('d/m/Y') }} - {{ $year->end_date->format('d/m/Y') }}</td>
                                <td class="text-muted">{{ $year->classrooms_count }} kelas</td>
                                <td>
                                    @if ($year->is_active)
                                        <span class="badge badge-success">Aktif</span>
                                    @else
                                        <span class="badge badge-muted">Nonaktif</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.academic-years.edit', $year) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.academic-years.destroy', $year) }}"
                                              data-confirm="Hapus tahun ajaran {{ $year->name }}?">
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