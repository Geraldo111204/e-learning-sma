@extends('layouts.app')

@section('title', $subject->exists ? 'Edit Mata Pelajaran' : 'Tambah Mata Pelajaran')

@section('content')
    <div class="max-w-lg bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <form method="POST"
              action="{{ $subject->exists ? route('admin.subjects.update', $subject) : route('admin.subjects.store') }}"
              class="space-y-4">
            @csrf
            @if ($subject->exists)
                @method('PUT')
            @endif

            <div>
                <label for="code" class="block text-[13.5px] font-extrabold mb-1">Kode (contoh: MTK)</label>
                <input id="code" name="code" type="text" value="{{ old('code', $subject->code) }}" required maxlength="10"
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                @error('code')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="name" class="block text-[13.5px] font-extrabold mb-1">Nama (contoh: Matematika)</label>
                <input id="name" name="name" type="text" value="{{ old('name', $subject->name) }}" required
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                @error('name')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="flex-1 rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Simpan</button>
                <a href="{{ route('admin.subjects.index') }}"
                   class="rounded-[14px] px-5 py-3 font-extrabold bg-[#f4f6fb] text-[#1f2540]">Batal</a>
            </div>
        </form>
    </div>
@endsection