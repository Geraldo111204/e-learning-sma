@extends('layouts.app')

@section('title', $year->exists ? 'Edit Tahun Ajaran' : 'Tambah Tahun Ajaran')

@section('content')
    <div class="card max-w-lg">
        <form method="POST"
              action="{{ $year->exists ? route('admin.academic-years.update', $year) : route('admin.academic-years.store') }}"
              class="space-y-4">
            @csrf
            @if ($year->exists)
                @method('PUT')
            @endif

            <div>
                <label for="name" class="label">Nama (contoh: 2026/2027)</label>
                <input id="name" name="name" type="text" value="{{ old('name', $year->name) }}" required
                       class="input">
                @error('name')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="start_date" class="label">Tanggal mulai</label>
                    <input id="start_date" name="start_date" type="date"
                           value="{{ old('start_date', $year->start_date?->format('Y-m-d')) }}" required
                           class="input">
                    @error('start_date')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="end_date" class="label">Tanggal selesai</label>
                    <input id="end_date" name="end_date" type="date"
                           value="{{ old('end_date', $year->end_date?->format('Y-m-d')) }}" required
                           class="input">
                    @error('end_date')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm font-bold">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $year->is_active))>
                Jadikan tahun ajaran aktif (yang lain otomatis nonaktif)
            </label>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="btn btn-primary flex-1">Simpan</button>
                <a href="{{ route('admin.academic-years.index') }}"
                   class="btn btn-ghost">Batal</a>
            </div>
        </form>
    </div>
@endsection