@extends('layouts.app')

@section('title', 'Import Siswa')
@section('subtitle', 'Daftarkan banyak siswa sekaligus.')

@section('content')
    <div class="max-w-2xl">
        <a href="{{ route('admin.users.index') }}" class="btn btn-ghost btn-sm mb-4">&larr; Daftar pengguna</a>
        <form method="POST" action="{{ route('admin.users.import.store') }}" class="card space-y-4">
            @csrf
            <div>
                <label class="label">Daftar siswa</label>
                <textarea name="rows" rows="10" class="input font-mono" required placeholder="Andi Wijaya, andi@sekolah.test&#10;Bunga Sari, bunga@sekolah.test">{{ old('rows') }}</textarea>
                <p class="hint">Satu siswa per baris: nama lalu email. Dua kolom dari Excel bisa langsung ditempel. Bila ada baris salah, tidak ada yang disimpan.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">Langsung tempatkan di kelas</label>
                    <select name="class_id" class="input">
                        <option value="">Nanti saja</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}" @selected(old('class_id') == $class->id)>{{ $class->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label">Password awal</label>
                    <input type="text" name="password" class="input" minlength="8" required value="{{ old('password') }}">
                    <p class="hint">Minta siswa menggantinya di menu Profil.</p>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Import Siswa</button>
        </form>
    </div>
@endsection
