@extends('layouts.app')

@section('title', $user->exists ? 'Edit Pengguna' : 'Tambah Pengguna')

@section('content')
    <div class="card max-w-lg">
        <form method="POST"
              action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}"
              class="space-y-4">
            @csrf
            @if ($user->exists)
                @method('PUT')
            @endif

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
                <label for="identity_number" class="label">NIS / NIP <span class="font-semibold text-muted">(opsional)</span></label>
                <input id="identity_number" name="identity_number" type="text" maxlength="30" value="{{ old('identity_number', $user->identity_number) }}"
                       class="input">
                @error('identity_number')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="role" class="label">Role</label>
                <select id="role" name="role" required
                        class="input">
                    @foreach (['guru' => 'Guru', 'siswa' => 'Siswa'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('role')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="label">
                    Password @if ($user->exists)<span class="text-muted font-semibold">(kosongkan kalau tidak diganti)</span>@endif
                </label>
                <input id="password" name="password" type="password" @if (! $user->exists) required @endif autocomplete="new-password"
                       class="input">
                <p class="hint">Password yang diatur admin bersifat sementara: pengguna wajib menggantinya saat masuk.</p>
                @error('password')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="label">Konfirmasi password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password"
                       class="input">
            </div>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="btn btn-primary flex-1">Simpan</button>
                <a href="{{ route('admin.users.index') }}"
                   class="btn btn-ghost">Batal</a>
            </div>
        </form>
    </div>
@endsection
