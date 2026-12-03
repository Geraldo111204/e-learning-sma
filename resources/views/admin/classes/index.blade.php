@extends('layouts.app')

@section('title', 'Kelas')
@section('subtitle', 'Kelola kelas X, XI, dan XII per tahun ajaran.')

@section('content')
    @php $grades = [10 => 'X', 11 => 'XI', 12 => 'XII']; @endphp

    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $classrooms->count() }} kelas</span>
            <a href="{{ route('admin.classes.create') }}"
               class="rounded-[14px] px-4 py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">+ Tambah</a>
        </div>

        @if ($classrooms->isEmpty())
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada kelas.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[14.5px]">
                    <thead>
                        <tr class="text-[#6b7394] text-[13px] border-b border-[#e6e9f4]">
                            <th class="py-3 pr-4 font-extrabold">Kelas</th>
                            <th class="py-3 pr-4 font-extrabold">Tingkat</th>
                            <th class="py-3 pr-4 font-extrabold">Tahun ajaran</th>
                            <th class="py-3 pr-4 font-extrabold">Siswa</th>
                            <th class="py-3 pr-4 font-extrabold">Penugasan</th>
                            <th class="py-3 font-extrabold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($classrooms as $classroom)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-4 font-bold">{{ $classroom->name }}</td>
                                <td class="py-3 pr-4"><span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">{{ $grades[$classroom->grade_level] ?? $classroom->grade_level }}</span></td>
                                <td class="py-3 pr-4 text-[#6b7394]">
                                    {{ $classroom->academicYear->name }}
                                    @if ($classroom->academicYear->is_active)
                                        <span class="ml-1 bg-[#dcf8ee] text-[#05694c] font-extrabold text-[11px] px-2 py-0.5 rounded-lg">Aktif</span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $classroom->members_count }} siswa</td>
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $classroom->teaching_assignments_count }} mapel</td>
                                <td class="py-3">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.classes.students.index', $classroom) }}"
                                           class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Siswa</a>
                                        <a href="{{ route('admin.classes.edit', $classroom) }}"
                                           class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Edit</a>
                                        <form method="POST" action="{{ route('admin.classes.destroy', $classroom) }}"
                                              onsubmit="return confirm('Hapus kelas {{ $classroom->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="bg-[#ffe3e4] text-[#e5383b] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px] cursor-pointer">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection