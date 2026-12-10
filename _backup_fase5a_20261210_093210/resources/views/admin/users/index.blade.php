@extends('layouts.app')

@section('title', 'Pengguna')
@section('subtitle', 'Kelola akun guru dan siswa.')

@section('content')
    @php
        $tabs = [null => 'Semua', 'guru' => 'Guru', 'siswa' => 'Siswa'];
    @endphp

    <div class="card">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <div class="flex items-center gap-2 flex-wrap">
                @foreach ($tabs as $value => $label)
                    <a href="{{ route('admin.users.index', $value ? ['role' => $value] : []) }}"
                       class="font-bold text-[13px] px-3.5 py-1.5 rounded-full {{ $role === $value ? 'bg-[#4f46e5] text-white' : 'bg-[#eef0ff] text-brand' }}">{{ $label }}</a>
                @endforeach
                <span class="text-muted font-bold text-[13px] ml-1">{{ $users->total() }} akun</span>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($role === null || $role === 'guru')
                    <a href="{{ route('admin.users.import', 'guru') }}" class="btn btn-ghost">Import guru</a>
                @endif
                @if ($role === null || $role === 'siswa')
                    <a href="{{ route('admin.users.import', 'siswa') }}" class="btn btn-ghost">Import siswa</a>
                @endif
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary">+ Tambah</a>
            </div>
        </div>

        @if ($users->isEmpty())
            <p class="empty">Belum ada pengguna.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                <td class="font-semibold">{{ $user->name }}</td>
                                <td class="text-muted">{{ $user->email }}</td>
                                <td><span class="badge badge-primary">{{ $user->role }}</span></td>
                                <td>
                                    @if ($user->is_active)
                                        <span class="badge badge-success">Aktif</span>
                                    @else
                                        <span class="badge badge-muted">Nonaktif</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.users.edit', $user) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.users.toggle', $user) }}"
                                              data-confirm="{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ $user->name }}?">
                                            @csrf
                                            @method('PATCH')
                                            @if ($user->is_active)
                                                <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                            @else
                                                <button type="submit" class="btn btn-soft btn-sm">Aktifkan</button>
                                            @endif
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $users->links() }}</div>
        @endif
    </div>
@endsection
