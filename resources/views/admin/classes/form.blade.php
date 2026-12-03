@extends('layouts.app')

@section('title', $classroom->exists ? 'Edit Kelas' : 'Tambah Kelas')

@section('content')
    <div class="max-w-lg bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        @if ($years->isEmpty())
            <p class="font-bold text-[#6b7394]">Belum ada tahun ajaran. Buat tahun ajaran dulu di menu Tahun Ajaran.</p>
        @else
            <form method="POST"
                  action="{{ $classroom->exists ? route('admin.classes.update', $classroom) : route('admin.classes.store') }}"
                  class="space-y-4">
                @csrf
                @if ($classroom->exists)
                    @method('PUT')
                @endif

                <div>
                    <label for="academic_year_id" class="block text-[13.5px] font-extrabold mb-1">Tahun ajaran</label>
                    <select id="academic_year_id" name="academic_year_id" required
                            class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0] bg-white">
                        <option value="">Pilih tahun ajaran</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected(old('academic_year_id', $classroom->academic_year_id) == $year->id)>
                                {{ $year->name }}{{ $year->is_active ? ' (aktif)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('academic_year_id')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="grade_level" class="block text-[13.5px] font-extrabold mb-1">Tingkat</label>
                    <select id="grade_level" name="grade_level" required
                            class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0] bg-white">
                        <option value="">Pilih tingkat</option>
                        @foreach ([10 => 'X', 11 => 'XI', 12 => 'XII'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('grade_level', $classroom->grade_level) == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('grade_level')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="name" class="block text-[13.5px] font-extrabold mb-1">Nama kelas (contoh: X-1)</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $classroom->name) }}" required
                           class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                    @error('name')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex gap-2.5 pt-2">
                    <button type="submit"
                            class="flex-1 rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Simpan</button>
                    <a href="{{ route('admin.classes.index') }}"
                       class="rounded-[14px] px-5 py-3 font-extrabold bg-[#f4f6fb] text-[#1f2540]">Batal</a>
                </div>
            </form>
        @endif
    </div>
@endsection