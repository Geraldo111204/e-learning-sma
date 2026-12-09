@extends('layouts.app')

@section('title', $classroom->exists ? 'Edit Kelas' : 'Tambah Kelas')

@section('content')
    <div class="card max-w-lg">
        @if ($years->isEmpty())
            <p class="font-bold text-muted">Belum ada tahun ajaran. Buat tahun ajaran dulu di menu Tahun Ajaran.</p>
        @else
            <form method="POST"
                  action="{{ $classroom->exists ? route('admin.classes.update', $classroom) : route('admin.classes.store') }}"
                  class="space-y-4">
                @csrf
                @if ($classroom->exists)
                    @method('PUT')
                @endif

                <div>
                    <label for="academic_year_id" class="label">Tahun ajaran</label>
                    <select id="academic_year_id" name="academic_year_id" required
                            class="input">
                        <option value="">Pilih tahun ajaran</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected(old('academic_year_id', $classroom->academic_year_id) == $year->id)>
                                {{ $year->name }}{{ $year->is_active ? ' (aktif)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('academic_year_id')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="grade_level" class="label">Tingkat</label>
                    <select id="grade_level" name="grade_level" required
                            class="input">
                        <option value="">Pilih tingkat</option>
                        @foreach ([10 => 'X', 11 => 'XI', 12 => 'XII'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('grade_level', $classroom->grade_level) == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('grade_level')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="name" class="label">Nama kelas (contoh: X-1)</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $classroom->name) }}" required
                           class="input">
                    @error('name')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex gap-2.5 pt-2">
                    <button type="submit"
                            class="btn btn-primary flex-1">Simpan</button>
                    <a href="{{ route('admin.classes.index') }}"
                       class="btn btn-ghost">Batal</a>
                </div>
            </form>
        @endif
    </div>
@endsection