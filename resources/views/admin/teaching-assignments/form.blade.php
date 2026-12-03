@extends('layouts.app')

@section('title', $assignment->exists ? 'Edit Penugasan Guru' : 'Tambah Penugasan Guru')

@section('content')
    <div class="max-w-lg bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        @if ($classes->isEmpty() || $subjects->isEmpty() || $teachers->isEmpty())
            <p class="font-bold text-[#6b7394]">
                Penugasan butuh minimal satu kelas, satu mata pelajaran, dan satu guru aktif.
                Lengkapi dulu di menu Kelas, Mata Pelajaran, dan Pengguna.
            </p>
        @else
            <form method="POST"
                  action="{{ $assignment->exists ? route('admin.teaching-assignments.update', $assignment) : route('admin.teaching-assignments.store') }}"
                  class="space-y-4">
                @csrf
                @if ($assignment->exists)
                    @method('PUT')
                @endif

                <div>
                    <label for="class_id" class="block text-[13.5px] font-extrabold mb-1">Kelas</label>
                    <select id="class_id" name="class_id" required
                            class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0] bg-white">
                        <option value="">Pilih kelas</option>
                        @foreach ($classes as $classroom)
                            <option value="{{ $classroom->id }}" @selected(old('class_id', $assignment->class_id) == $classroom->id)>
                                {{ $classroom->name }} ({{ $classroom->academicYear->name }})
                            </option>
                        @endforeach
                    </select>
                    @error('class_id')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="subject_id" class="block text-[13.5px] font-extrabold mb-1">Mata pelajaran</label>
                    <select id="subject_id" name="subject_id" required
                            class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0] bg-white">
                        <option value="">Pilih mata pelajaran</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected(old('subject_id', $assignment->subject_id) == $subject->id)>
                                {{ $subject->name }} ({{ $subject->code }})
                            </option>
                        @endforeach
                    </select>
                    @error('subject_id')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="teacher_id" class="block text-[13.5px] font-extrabold mb-1">Guru</label>
                    <select id="teacher_id" name="teacher_id" required
                            class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0] bg-white">
                        <option value="">Pilih guru</option>
                        @foreach ($teachers as $teacher)
                            <option value="{{ $teacher->id }}" @selected(old('teacher_id', $assignment->teacher_id) == $teacher->id)>
                                {{ $teacher->name }}{{ $teacher->is_active ? '' : ' (nonaktif)' }}
                            </option>
                        @endforeach
                    </select>
                    @error('teacher_id')
                        <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex gap-2.5 pt-2">
                    <button type="submit"
                            class="flex-1 rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Simpan</button>
                    <a href="{{ route('admin.teaching-assignments.index') }}"
                       class="rounded-[14px] px-5 py-3 font-extrabold bg-[#f4f6fb] text-[#1f2540]">Batal</a>
                </div>
            </form>
        @endif
    </div>
@endsection