@extends('layouts.app')

@section('title', $assignment->exists ? 'Edit Penugasan Guru' : 'Tambah Penugasan Guru')

@section('content')
    <div class="card max-w-lg">
        @if ($classes->isEmpty() || $subjects->isEmpty() || $teachers->isEmpty())
            <p class="font-bold text-muted">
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
                    <label for="class_id" class="label">Kelas</label>
                    <select id="class_id" name="class_id" required
                            class="input">
                        <option value="">Pilih kelas</option>
                        @foreach ($classes as $classroom)
                            <option value="{{ $classroom->id }}" @selected(old('class_id', $assignment->class_id) == $classroom->id)>
                                {{ $classroom->name }} ({{ $classroom->academicYear->name }})
                            </option>
                        @endforeach
                    </select>
                    @error('class_id')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="subject_id" class="label">Mata pelajaran</label>
                    <select id="subject_id" name="subject_id" required
                            class="input">
                        <option value="">Pilih mata pelajaran</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected(old('subject_id', $assignment->subject_id) == $subject->id)>
                                {{ $subject->name }} ({{ $subject->code }})
                            </option>
                        @endforeach
                    </select>
                    @error('subject_id')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="teacher_id" class="label">Guru</label>
                    <select id="teacher_id" name="teacher_id" required
                            class="input">
                        <option value="">Pilih guru</option>
                        @foreach ($teachers as $teacher)
                            <option value="{{ $teacher->id }}" @selected(old('teacher_id', $assignment->teacher_id) == $teacher->id)>
                                {{ $teacher->name }}{{ $teacher->is_active ? '' : ' (nonaktif)' }}
                            </option>
                        @endforeach
                    </select>
                    @error('teacher_id')
                        <p class="error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex gap-2.5 pt-2">
                    <button type="submit"
                            class="btn btn-primary flex-1">Simpan</button>
                    <a href="{{ route('admin.teaching-assignments.index') }}"
                       class="btn btn-ghost">Batal</a>
                </div>
            </form>
        @endif
    </div>
@endsection