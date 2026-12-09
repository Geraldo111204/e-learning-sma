@extends('layouts.app')

@section('title', 'Profil')
@section('subtitle', 'Kelola data diri dan password akunmu.')

@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="card self-start">
            <h3 class="font-bold mb-4">Data diri</h3>
            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="name" class="label">Nama</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                           class="input">
                    @error('name')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="email" class="label">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                           class="input">
                    @error('email')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <span class="label">Role</span>
                    <span class="badge badge-primary">{{ $user->role }}</span>
                </div>

                <button type="submit"
                        class="btn btn-primary w-full">Simpan</button>
            </form>
        </div>

        <div class="card self-start">
            <h3 class="font-bold mb-4">Ganti password</h3>
            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="current_password" class="label">Password lama</label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password"
                           class="input">
                    @error('current_password', 'password')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="label">Password baru</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password"
                           class="input">
                    @error('password', 'password')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="label">Konfirmasi password baru</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                           class="input">
                </div>

                <button type="submit"
                        class="btn btn-primary w-full">Ganti password</button>
            </form>
        </div>
    </div>
@endsection