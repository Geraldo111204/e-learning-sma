@extends('layouts.app')

@section('title', 'Penugasan Guru')
@section('subtitle', 'Tentukan guru yang mengajar tiap mata pelajaran di tiap kelas.')

@section('content')
    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <form method="GET" action="{{ route('admin.teaching-assignments.index') }}" class="flex items-center gap-2 flex-wrap">
                <select name="class_id" onchange="this.form.submit()"
                        class="rounded-xl border-2 border-[#e6e9f4] px-3 py-2 text-sm font-bold outline-none focus:border-[#5b4fe0] bg-white">
                    <option value="">Semua kelas</option>
                    @foreach ($classes as $classroom)
                        <option value="{{ $classroom->id }}" @selected((string) $classId === (string) $classroom->id)>
                            {{ $classroom->name }} ({{ $classroom->academicYear->name }})
                        </option>
                    @endforeach
                </select>
                <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $assignments->count() }} penugasan</span>
            </form>
            <a href="{{ route('admin.teaching-assignments.create', $classId ? ['class_id' => $classId] : []) }}"
               class="rounded-[14px] px-4 py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">+ Tambah</a>
        </div>

        @if ($assignments->isEmpty())
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada penugasan.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[14.5px]">
                    <thead>
                        <tr class="text-[#6b7394] text-[13px] border-b border-[#e6e9f4]">
                            <th class="py-3 pr-4 font-extrabold">Kelas</th>
                            <th class="py-3 pr-4 font-extrabold">Tahun ajaran</th>
                            <th class="py-3 pr-4 font-extrabold">Mata pelajaran</th>
                            <th class="py-3 pr-4 font-extrabold">Guru</th>
                            <th class="py-3 font-extrabold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($assignments as $assignment)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-4 font-bold">{{ $assignment->classroom->name }}</td>
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $assignment->classroom->academicYear->name }}</td>
                                <td class="py-3 pr-4">
                                    <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">{{ $assignment->subject->code }}</span>
                                    <span class="ml-1 font-bold">{{ $assignment->subject->name }}</span>
                                </td>
                                <td class="py-3 pr-4">
                                    {{ $assignment->teacher->name }}
                                    @unless ($assignment->teacher->is_active)
                                        <span class="ml-1 bg-[#f4f6fb] text-[#6b7394] font-extrabold text-[11px] px-2 py-0.5 rounded-lg">Nonaktif</span>
                                    @endunless
                                </td>
                                <td class="py-3">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.teaching-assignments.edit', $assignment) }}"
                                           class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Edit</a>
                                        <form method="POST" action="{{ route('admin.teaching-assignments.destroy', $assignment) }}"
                                              onsubmit="return confirm('Hapus penugasan {{ $assignment->subject->name }} di {{ $assignment->classroom->name }}?')">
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