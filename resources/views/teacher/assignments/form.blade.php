@extends('layouts.app')

@section('title', $assignment->exists ? 'Ubah Tugas' : 'Buat Tugas')

@section('content')
    @include('assessment._alerts')

    <div class="card max-w-2xl">
        <form method="POST" enctype="multipart/form-data" class="space-y-4"
              action="{{ $assignment->exists ? route('teacher.assignments.update', $assignment) : route('teacher.assignments.store') }}">
            @csrf
            @if ($assignment->exists) @method('PUT') @endif

            @if ($assignment->exists)
                <div>
                    <span class="label">Mata pelajaran dan kelas</span>
                    <span class="font-bold">{{ $labels[$assignment->teaching_assignment_id] ?? '-' }}</span>
                </div>
            @else
                <div>
                    <label for="teaching_assignment_id" class="label">Mata pelajaran dan kelas</label>
                    <select id="teaching_assignment_id" name="teaching_assignment_id" required
                            class="input">
                        <option value="">Pilih</option>
                        @foreach ($labels as $id => $label)
                            <option value="{{ $id }}" @selected(old('teaching_assignment_id', $assignment->teaching_assignment_id) == $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label for="title" class="label">Judul tugas</label>
                <input id="title" name="title" type="text" value="{{ old('title', $assignment->title) }}" required
                       class="input">
            </div>

            <div>
                <label for="instructions" class="label">Instruksi</label>
                <textarea id="instructions" name="instructions" rows="5" required
                          class="input">{{ old('instructions', $assignment->instructions) }}</textarea>
            </div>

            <div>
                <label for="deadline_at" class="label">Batas pengumpulan</label>
                <input id="deadline_at" name="deadline_at" type="datetime-local" required
                       value="{{ old('deadline_at', $assignment->deadline_at?->format('Y-m-d\TH:i')) }}"
                       class="input">
            </div>

            <div>
                <label for="attachment" class="label">Lampiran (opsional, maks 10 MB)</label>
                <input id="attachment" name="attachment" type="file"
                       class="input">
                @if ($assignment->attachment_path)
                    <p class="text-[13px] text-muted mt-1">Lampiran saat ini: {{ \App\Support\StoredFile::name($assignment->attachment_path) }} (unggah baru untuk mengganti)</p>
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
                        class="btn btn-primary flex-1">Simpan</button>
                <a href="{{ route('teacher.assignments.index') }}"
                   class="btn btn-ghost">Batal</a>
            </div>
        </form>
    </div>
@endsection
