@extends('layouts.app')

@section('title', $assignment->exists ? 'Ubah Tugas' : 'Buat Tugas')

@section('content')
    @include('assessment._alerts')

    <div class="max-w-2xl bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <form method="POST" enctype="multipart/form-data" class="space-y-4"
              action="{{ $assignment->exists ? route('teacher.assignments.update', $assignment) : route('teacher.assignments.store') }}">
            @csrf
            @if ($assignment->exists) @method('PUT') @endif

            @if ($assignment->exists)
                <div>
                    <span class="block text-[13.5px] font-extrabold mb-1">Mata pelajaran dan kelas</span>
                    <span class="font-bold">{{ $labels[$assignment->teaching_assignment_id] ?? '-' }}</span>
                </div>
            @else
                <div>
                    <label for="teaching_assignment_id" class="block text-[13.5px] font-extrabold mb-1">Mata pelajaran dan kelas</label>
                    <select id="teaching_assignment_id" name="teaching_assignment_id" required
                            class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0] bg-white">
                        <option value="">Pilih</option>
                        @foreach ($labels as $id => $label)
                            <option value="{{ $id }}" @selected(old('teaching_assignment_id') == $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label for="title" class="block text-[13.5px] font-extrabold mb-1">Judul tugas</label>
                <input id="title" name="title" type="text" value="{{ old('title', $assignment->title) }}" required
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
            </div>

            <div>
                <label for="instructions" class="block text-[13.5px] font-extrabold mb-1">Instruksi</label>
                <textarea id="instructions" name="instructions" rows="5" required
                          class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">{{ old('instructions', $assignment->instructions) }}</textarea>
            </div>

            <div>
                <label for="deadline_at" class="block text-[13.5px] font-extrabold mb-1">Batas pengumpulan</label>
                <input id="deadline_at" name="deadline_at" type="datetime-local" required
                       value="{{ old('deadline_at', $assignment->deadline_at?->format('Y-m-d\TH:i')) }}"
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
            </div>

            <div>
                <label for="attachment" class="block text-[13.5px] font-extrabold mb-1">Lampiran (opsional, maks 10 MB)</label>
                <input id="attachment" name="attachment" type="file"
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 bg-white">
                @if ($assignment->attachment_path)
                    <p class="text-[13px] text-[#6b7394] mt-1">Lampiran saat ini: {{ \App\Support\StoredFile::name($assignment->attachment_path) }} (unggah baru untuk mengganti)</p>
                @endif
            </div>

            <div>
                <input type="hidden" name="is_published" value="0">
                <label class="inline-flex items-center gap-2 text-sm font-bold">
                    <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $assignment->is_published))>
                    Publikasikan (siswa bisa melihat tugas ini)
                </label>
            </div>

            <div class="flex gap-2.5 pt-2">
                <button type="submit"
                        class="flex-1 rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Simpan</button>
                <a href="{{ route('teacher.assignments.index') }}"
                   class="rounded-[14px] px-5 py-3 font-extrabold bg-[#f4f6fb] text-[#1f2540]">Batal</a>
            </div>
        </form>
    </div>
@endsection
