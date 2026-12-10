@extends('layouts.app')

@section('title', $subject->exists ? 'Edit Mata Pelajaran' : 'Tambah Mata Pelajaran')

@section('content')
    <div class="card max-w-lg">
        <form method="POST"
              action="{{ $subject->exists ? route('admin.subjects.update', $subject) : route('admin.subjects.store') }}"
              class="space-y-4">
            @csrf
            @if ($subject->exists)
                @method('PUT')
            @endif

            <div>
                <label for="code" class="label">Kode (contoh: MTK)</label>
                <input id="code" name="code" type="text" value="{{ old('code', $subject->code) }}" required maxlength="10"
                       class="input">
                @error('code')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="name" class="label">Nama (contoh: Matematika)</label>
                <input id="name" name="name" type="text" value="{{ old('name', $subject->name) }}" required
                       class="input">
                @error('name')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="kkm" class="label">KKM (0 sampai 100)</label>
                <input id="kkm" name="kkm" type="number" min="0" max="100" value="{{ old('kkm', $subject->kkm ?? \App\Support\GradeCalculator::DEFAULT_KKM) }}" required
                       class="input !w-32">
                <p class="hint">Nilai akhir di bawah KKM ditandai di rekap guru dan nilai siswa. Predikat A sampai D dihitung dari KKM ini.</p>
                @error('kkm')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="btn btn-primary flex-1">Simpan</button>
                <a href="{{ route('admin.subjects.index') }}"
                   class="btn btn-ghost">Batal</a>
            </div>
        </form>
    </div>
@endsection
