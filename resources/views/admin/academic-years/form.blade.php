@extends('layouts.app')

@section('title', $year->exists ? 'Edit Tahun Ajaran' : 'Tambah Tahun Ajaran')

@section('content')
    <div class="max-w-lg bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <form method="POST"
              action="{{ $year->exists ? route('admin.academic-years.update', $year) : route('admin.academic-years.store') }}"
              class="space-y-4">
            @csrf
            @if ($year->exists)
                @method('PUT')
            @endif

            <div>
                <label for="name" class="block text-[13.5px] font-extrabold mb-1">Nama (contoh: 2026/2027)</label>
                <input id="name" name="name" type="text" value="{{ old('name', $year->name) }}" required
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                @error('name')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="start_date" class="block text-[13.5px] font-extrabold mb-1">Tanggal mulai</label>
                    <input id="start_date" name="start_date" type="date"
                           value="{{ old('start_date', $year->start_date?->format('Y-m-d')) }}" required
                           class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                    @error('start_date')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="end_date" class="block text-[13.5px] font-extrabold mb-1">Tanggal selesai</label>
                    <input id="end_date" name="end_date" type="date"
                           value="{{ old('end_date', $year->end_date?->format('Y-m-d')) }}" required
                           class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                    @error('end_date')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm font-bold">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $year->is_active))>
                Jadikan tahun ajaran aktif (yang lain otomatis nonaktif)
            </label>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="flex-1 rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Simpan</button>
                <a href="{{ route('admin.academic-years.index') }}"
                   class="rounded-[14px] px-5 py-3 font-extrabold bg-[#f4f6fb] text-[#1f2540]">Batal</a>
            </div>
        </form>
    </div>
@endsection