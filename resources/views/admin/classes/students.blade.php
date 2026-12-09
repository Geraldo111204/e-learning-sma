@extends('layouts.app')

@section('title', 'Siswa Kelas ' . $classroom->name)
@section('subtitle', 'Tahun ajaran ' . $classroom->academicYear->name . '. Satu siswa hanya boleh di satu kelas per tahun ajaran.')

@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="card">
            <div class="flex items-center justify-between gap-3 mb-4">
                <span class="badge badge-primary">{{ $members->count() }} siswa di kelas ini</span>
                <a href="{{ route('admin.classes.index') }}"
                   class="btn btn-ghost">Kembali</a>
            </div>

            @if ($members->isEmpty())
                <p class="empty">Belum ada siswa di kelas ini.</p>
            @else
                <table class="table">
                    <tbody>
                        @foreach ($members as $student)
                            <tr>
                                <td>
                                    <div class="font-bold">{{ $student->name }}</div>
                                    <div class="text-[13px] text-muted">{{ $student->email }}</div>
                                </td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('admin.classes.students.destroy', [$classroom, $student]) }}"
                                          data-confirm="Keluarkan {{ $student->name }} dari {{ $classroom->name }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Keluarkan</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="card">
            <h3 class="font-bold mb-1">Tambah siswa</h3>
            <p class="text-[13px] text-muted font-semibold mb-4">Hanya siswa aktif yang belum punya kelas di {{ $classroom->academicYear->name }} yang muncul.</p>

            @if ($available->isEmpty())
                <p class="empty">Tidak ada siswa yang tersedia.</p>
            @else
                <form method="POST" action="{{ route('admin.classes.students.store', $classroom) }}">
                    @csrf

                    <label class="flex items-center gap-2 text-[13px] font-bold text-brand mb-2">
                        <input type="checkbox" id="check-all"> Pilih semua
                    </label>

                    <div class="max-h-80 overflow-y-auto rounded-xl border-2 border-line divide-y divide-line">
                        @foreach ($available as $student)
                            <label class="flex items-center gap-3 px-3.5 py-2.5 cursor-pointer">
                                <input type="checkbox" name="student_ids[]" value="{{ $student->id }}" class="student-check"
                                       @checked(in_array($student->id, old('student_ids', [])))>
                                <span>
                                    <span class="font-bold">{{ $student->name }}</span>
                                    <span class="block text-[13px] text-muted">{{ $student->email }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>

                    @error('student_ids')
                        <p class="error">{{ $message }}</p>
                    @enderror
                    @error('student_ids.*')
                        <p class="error">{{ $message }}</p>
                    @enderror

                    <button type="submit"
                            class="btn btn-primary mt-4 w-full">Tempatkan ke {{ $classroom->name }}</button>
                </form>

                <script>
                    document.getElementById('check-all').addEventListener('change', function () {
                        document.querySelectorAll('.student-check').forEach(function (c) { c.checked = this.checked; }, this);
                    });
                </script>
            @endif
        </div>
    </div>
@endsection