@extends('layouts.app')

@section('title', 'Profil')
@section('subtitle', 'Kelola data diri dan password akunmu.')

@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 self-start">
            <h3 class="font-extrabold mb-4">Data diri</h3>
            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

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
                    <span class="block text-[13.5px] font-extrabold mb-1">Role</span>
                    <span class="inline-block bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-lg capitalize">{{ $user->role }}</span>
                </div>

                <button type="submit"
                        class="w-full rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Simpan</button>
            </form>
        </div>

        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 self-start">
            <h3 class="font-extrabold mb-4">Ganti password</h3>
            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="current_password" class="block text-[13.5px] font-extrabold mb-1">Password lama</label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password"
                           class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                    @error('current_password', 'password')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-[13.5px] font-extrabold mb-1">Password baru</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password"
                           class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                    @error('password', 'password')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-[13.5px] font-extrabold mb-1">Konfirmasi password baru</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                           class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                </div>

                <button type="submit"
                        class="w-full rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Ganti password</button>
            </form>
        </div>
    </div>
@endsection