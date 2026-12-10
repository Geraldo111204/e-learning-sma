@extends('layouts.app')

@section('title', 'Peringatan Siswa')
@section('subtitle', 'Catat dan pantau peringatan resmi untuk siswa.')

@section('content')
    <div class="mb-5 grid gap-4 sm:grid-cols-3">
        <div class="stat"><div class="stat-label">Peringatan aktif</div><div class="stat-value">{{ $stats['active'] }}</div></div>
        <div class="stat"><div class="stat-label">Belum dibaca siswa</div><div class="stat-value">{{ $stats['pending'] }}</div></div>
        <div class="stat"><div class="stat-label">Total riwayat</div><div class="stat-value">{{ $stats['total'] }}</div></div>
    </div>

    <div class="card">
        <div class="card-head">
            <form method="GET" action="{{ route('admin.warnings.index') }}" class="flex flex-1 flex-wrap items-end gap-2">
                <label class="label !mb-0">Siswa
                    <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Nama atau email" class="input mt-1.5 !w-44">
                </label>
                <label class="label !mb-0">Kelas
                    <select name="class_id" class="input mt-1.5 !w-40">
                        <option value="">Semua</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}" @selected($filters['class_id'] == $class->id)>{{ $class->name }} ({{ $class->academicYear->name }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="label !mb-0">Kategori
                    <select name="category" class="input mt-1.5 !w-36">
                        <option value="">Semua</option>
                        @foreach (\App\Models\StudentWarning::CATEGORIES as $key => $name)
                            <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="label !mb-0">Tingkat
                    <select name="level" class="input mt-1.5 !w-32">
                        <option value="">Semua</option>
                        @foreach (\App\Models\StudentWarning::LEVELS as $key => $name)
                            <option value="{{ $key }}" @selected($filters['level'] === $key)>{{ $key }} - {{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="label !mb-0">Status
                    <select name="status" class="input mt-1.5 !w-32">
                        <option value="">Semua</option>
                        <option value="aktif" @selected($filters['status'] === 'aktif')>Aktif</option>
                        <option value="dicabut" @selected($filters['status'] === 'dicabut')>Dicabut</option>
                    </select>
                </label>
                <button type="submit" class="btn btn-soft">Terapkan</button>
                <a href="{{ route('admin.warnings.index') }}" class="btn btn-ghost">Reset</a>
            </form>
            <a href="{{ route('admin.warnings.create') }}" class="btn btn-primary">+ Buat peringatan</a>
        </div>

        @if ($warnings->isEmpty())
            <p class="empty">Belum ada peringatan yang cocok.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Siswa</th><th>Kelas</th><th>Kategori</th><th>Tingkat</th><th>Isi</th><th>Status</th><th>Tanggal</th><th class="text-right">Aksi</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($warnings as $warning)
                            <tr>
                                <td class="font-semibold">
                                    <a href="{{ route('admin.warnings.student', $warning->student_id) }}" class="hover:text-brand">{{ $warning->student->name }}</a>
                                </td>
                                <td class="text-muted">{{ $warning->classroom->name }}</td>
                                <td>{{ $warning->category_label }}</td>
                                <td><span class="badge {{ $warning->level_badge }}">{{ $warning->level }} &middot; {{ $warning->level_label }}</span></td>
                                <td class="max-w-xs text-muted">{{ \Illuminate\Support\Str::limit($warning->message, 80) }}</td>
                                <td><span class="badge {{ $warning->status_badge }}">{{ $warning->status_label }}</span></td>
                                <td class="whitespace-nowrap text-muted">{{ $warning->created_at->format('d M Y') }}</td>
                                <td>
                                    <div class="flex flex-col items-end gap-1">
                                        <a href="{{ route('admin.warnings.student', $warning->student_id) }}" class="btn btn-ghost btn-sm">Riwayat</a>
                                        @include('admin.warnings._revoke', ['warning' => $warning])
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $warnings->links() }}</div>
        @endif
    </div>
@endsection
