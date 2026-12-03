@extends('layouts.app')

@section('title', 'Siswa Kelas ' . $classroom->name)
@section('subtitle', 'Tahun ajaran ' . $classroom->academicYear->name . '. Satu siswa hanya boleh di satu kelas per tahun ajaran.')

@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
            <div class="flex items-center justify-between gap-3 mb-4">
                <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $members->count() }} siswa di kelas ini</span>
                <a href="{{ route('admin.classes.index') }}"
                   class="rounded-[14px] px-4 py-2 font-extrabold text-sm bg-[#f4f6fb] text-[#1f2540]">Kembali</a>
            </div>

            @if ($members->isEmpty())
                <p class="text-center text-[#6b7394] font-bold py-10">Belum ada siswa di kelas ini.</p>
            @else
                <table class="w-full text-left text-[14.5px]">
                    <tbody>
                        @foreach ($members as $student)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-3">
                                    <div class="font-bold">{{ $student->name }}</div>
                                    <div class="text-[13px] text-[#6b7394]">{{ $student->email }}</div>
                                </td>
                                <td class="py-3 text-right">
                                    <form method="POST" action="{{ route('admin.classes.students.destroy', [$classroom, $student]) }}"
                                          onsubmit="return confirm('Keluarkan {{ $student->name }} dari {{ $classroom->name }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="bg-[#ffe3e4] text-[#e5383b] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px] cursor-pointer">Keluarkan</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
            <h3 class="font-extrabold mb-1">Tambah siswa</h3>
            <p class="text-[13px] text-[#6b7394] font-semibold mb-4">Hanya siswa aktif yang belum punya kelas di {{ $classroom->academicYear->name }} yang muncul.</p>

            @if ($available->isEmpty())
                <p class="text-center text-[#6b7394] font-bold py-10">Tidak ada siswa yang tersedia.</p>
            @else
                <form method="POST" action="{{ route('admin.classes.students.store', $classroom) }}">
                    @csrf

                    <label class="flex items-center gap-2 text-[13px] font-extrabold text-[#5b4fe0] mb-2">
                        <input type="checkbox" id="check-all"> Pilih semua
                    </label>

                    <div class="max-h-80 overflow-y-auto rounded-xl border-2 border-[#e6e9f4] divide-y divide-[#e6e9f4]">
                        @foreach ($available as $student)
                            <label class="flex items-center gap-3 px-3.5 py-2.5 cursor-pointer">
                                <input type="checkbox" name="student_ids[]" value="{{ $student->id }}" class="student-check"
                                       @checked(in_array($student->id, old('student_ids', [])))>
                                <span>
                                    <span class="font-bold">{{ $student->name }}</span>
                                    <span class="block text-[13px] text-[#6b7394]">{{ $student->email }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>

                    @error('student_ids')
                        <p class="text-sm text-[#e5383b] font-semibold mt-2">{{ $message }}</p>
                    @enderror
                    @error('student_ids.*')
                        <p class="text-sm text-[#e5383b] font-semibold mt-2">{{ $message }}</p>
                    @enderror

                    <button type="submit"
                            class="mt-4 w-full rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">Tempatkan ke {{ $classroom->name }}</button>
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