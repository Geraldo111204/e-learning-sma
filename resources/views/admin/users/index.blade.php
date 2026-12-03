@extends('layouts.app')

@section('title', 'Pengguna')
@section('subtitle', 'Kelola akun guru dan siswa.')

@section('content')
    @php
        $tabs = [null => 'Semua', 'guru' => 'Guru', 'siswa' => 'Siswa'];
    @endphp

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <div class="flex items-center gap-2 flex-wrap">
                @foreach ($tabs as $value => $label)
                    <a href="{{ route('admin.users.index', $value ? ['role' => $value] : []) }}"
                       class="font-extrabold text-[13px] px-3.5 py-1.5 rounded-full {{ $role === $value ? 'bg-[#5b4fe0] text-white' : 'bg-[#eeecff] text-[#5b4fe0]' }}">{{ $label }}</a>
                @endforeach
                <span class="text-[#6b7394] font-bold text-[13px] ml-1">{{ $users->total() }} akun</span>
            </div>
            <a href="{{ route('admin.users.create') }}"
               class="rounded-[14px] px-4 py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">+ Tambah</a>
        </div>

        @if ($users->isEmpty())
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada pengguna.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[14.5px]">
                    <thead>
                        <tr class="text-[#6b7394] text-[13px] border-b border-[#e6e9f4]">
                            <th class="py-3 pr-4 font-extrabold">Nama</th>
                            <th class="py-3 pr-4 font-extrabold">Email</th>
                            <th class="py-3 pr-4 font-extrabold">Role</th>
                            <th class="py-3 pr-4 font-extrabold">Status</th>
                            <th class="py-3 font-extrabold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-4 font-bold">{{ $user->name }}</td>
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $user->email }}</td>
                                <td class="py-3 pr-4"><span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg capitalize">{{ $user->role }}</span></td>
                                <td class="py-3 pr-4">
                                    @if ($user->is_active)
                                        <span class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">Aktif</span>
                                    @else
                                        <span class="bg-[#f4f6fb] text-[#6b7394] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="py-3">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.users.edit', $user) }}"
                                           class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Edit</a>
                                        <form method="POST" action="{{ route('admin.users.toggle', $user) }}"
                                              onsubmit="return confirm('{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ $user->name }}?')">
                                            @csrf
                                            @method('PATCH')
                                            @if ($user->is_active)
                                                <button type="submit" class="bg-[#ffe3e4] text-[#e5383b] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px] cursor-pointer">Nonaktifkan</button>
                                            @else
                                                <button type="submit" class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px] cursor-pointer">Aktifkan</button>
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