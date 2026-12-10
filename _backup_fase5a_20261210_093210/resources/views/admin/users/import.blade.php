@extends('layouts.app')

@section('title', 'Import '.($role === 'guru' ? 'Guru' : 'Siswa'))
@section('subtitle', 'Daftarkan banyak '.$role.' sekaligus.')

@section('content')
    <div class="max-w-2xl">
        <a href="{{ route('admin.users.index', ['role' => $role]) }}" class="btn btn-ghost btn-sm mb-4">&larr; Daftar pengguna</a>
        <form method="POST" action="{{ route('admin.users.import.store', $role) }}" class="card space-y-4">
            @csrf
            <div>
                <label class="label">Daftar {{ $role }}</label>
                <textarea name="rows" rows="10" class="input font-mono" required
                          placeholder="{{ $role === 'guru' ? 'Pak Andi Wijaya, andi@sekolah.test&#10;Bu Bunga Sari, bunga@sekolah.test' : 'Andi Wijaya, andi@sekolah.test&#10;Bunga Sari, bunga@sekolah.test' }}">{{ old('rows') }}</textarea>
                <p class="hint">Satu {{ $role }} per baris: nama lalu email. Pemisah koma, titik koma, atau tab (dua kolom dari Excel bisa langsung ditempel). Bila ada baris salah, tidak ada yang disimpan.</p>
            </div>
            <div class="grid gap-4 {{ $role === 'siswa' ? 'sm:grid-cols-2' : '' }}">
                @if ($role === 'siswa')
                    <div>
                        <label class="label">Langsung tempatkan di kelas</label>
                        <select name="class_id" class="input">
                            <option value="">Nanti saja</option>
                            @foreach ($classes as $class)
                                <option value="{{ $class->id }}" @selected(old('class_id') == $class->id)>{{ $class->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div>
                    <label class="label">Password awal</label>
                    <input type="text" name="password" class="input" minlength="8" required value="{{ old('password') }}">
                    <p class="hint">Minta {{ $role }} menggantinya di menu Profil.</p>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Import {{ $role === 'guru' ? 'Guru' : 'Siswa' }}</button>
        </form>
    </div>
@endsection
