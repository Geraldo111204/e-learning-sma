@extends('layouts.app')

@section('title', 'Pengguna')
@section('subtitle', 'Kelola akun guru dan siswa.')

@section('content')
    @php
        $tabs = [null => 'Semua', 'guru' => 'Guru', 'siswa' => 'Siswa'];
        $reset = session('reset_password');
    @endphp

    @if ($reset)
        <div class="notice notice-warning" role="alert">
            Password baru untuk <b>{{ $reset['name'] }}</b> ({{ $reset['email'] }}):
            <code class="select-all rounded bg-white px-2 py-0.5 font-mono text-base font-bold">{{ $reset['password'] }}</code>
            <div class="mt-1 font-normal">Catat dan sampaikan sekarang, password ini tidak akan ditampilkan lagi. Pengguna wajib menggantinya saat masuk.</div>
        </div>
    @endif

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

        <form method="GET" action="{{ route('admin.users.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
            @if ($role)
                <input type="hidden" name="role" value="{{ $role }}">
            @endif
            <label class="label !mb-0">Cari
                <input type="text" name="q" value="{{ $q }}" placeholder="Nama, email, atau NIS/NIP" class="input mt-1.5 !w-64">
            </label>
            <label class="label !mb-0">Status
                <select name="status" class="input mt-1.5 !w-32">
                    <option value="">Semua</option>
                    <option value="aktif" @selected($status === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected($status === 'nonaktif')>Nonaktif</option>
                </select>
            </label>
            <button type="submit" class="btn btn-soft">Terapkan</button>
            <a href="{{ route('admin.users.index', $role ? ['role' => $role] : []) }}" class="btn btn-ghost">Reset</a>
        </form>

        @if ($users->isEmpty())
            <p class="empty">Tidak ada pengguna yang cocok.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>NIS/NIP</th>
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
                                <td class="text-muted">{{ $user->identity_number ?: '-' }}</td>
                                <td><span class="badge badge-primary">{{ $user->role }}</span></td>
                                <td>
                                    @if ($user->is_active)
                                        <span class="badge badge-success">Aktif</span>
                                    @else
                                        <span class="badge badge-muted">Nonaktif</span>
                                    @endif
                                    @if ($user->must_change_password)
                                        <span class="badge badge-warning ml-1">Wajib ganti password</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <a href="{{ route('admin.users.edit', $user) }}"
                                           class="btn btn-soft btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
                                              data-confirm="Reset password {{ $user->name }}? Password lamanya tidak berlaku lagi.">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm">Reset password</button>
                                        </form>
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
