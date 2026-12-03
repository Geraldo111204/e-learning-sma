@extends('layouts.app')

@section('title', $user->exists ? 'Edit Pengguna' : 'Tambah Pengguna')

@section('content')
    <div class="max-w-lg bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <form method="POST"
              action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}"
              class="space-y-4">
            @csrf
            @if ($user->exists)
                @method('PUT')
            @endif

            <div>
                <label for="name" class="block text-[13.5px] font-extrabold mb-1">Nama</label>
                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                @error('name')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="email" class="block text-[13.5px] font-extrabold mb-1">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                @error('email')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="role" class="block text-[13.5px] font-extrabold mb-1">Role</label>
                <select id="role" name="role" required
                        class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0] bg-white">
                    @foreach (['guru' => 'Guru', 'siswa' => 'Siswa'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('role')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-[13.5px] font-extrabold mb-1">
                    Password @if ($user->exists)<span class="text-[#6b7394] font-semibold">(kosongkan kalau tidak diganti)</span>@endif
                </label>
                <input id="password" name="password" type="password" @if (! $user->exists) required @endif autocomplete="new-password"
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                @error('password')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-[13.5px] font-extrabold mb-1">Konfirmasi password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password"
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
            </div>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="flex-1 rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Simpan</button>
                <a href="{{ route('admin.users.index') }}"
                   class="rounded-[14px] px-5 py-3 font-extrabold bg-[#f4f6fb] text-[#1f2540]">Batal</a>
            </div>
        </form>
    </div>
@endsection