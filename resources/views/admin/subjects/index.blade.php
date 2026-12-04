@extends('layouts.app')

@section('title', 'Mata Pelajaran')
@section('subtitle', 'Kelola daftar mata pelajaran.')

@section('content')
    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $subjects->count() }} mata pelajaran</span>
            <a href="{{ route('admin.subjects.create') }}"
               class="rounded-[14px] px-4 py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">+ Tambah</a>
        </div>

        @if ($subjects->isEmpty())
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada mata pelajaran.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[14.5px]">
                    <thead>
                        <tr class="text-[#6b7394] text-[13px] border-b border-[#e6e9f4]">
                            <th class="py-3 pr-4 font-extrabold">Kode</th>
                            <th class="py-3 pr-4 font-extrabold">Nama</th>
                            <th class="py-3 pr-4 font-extrabold">Penugasan</th>
                            <th class="py-3 font-extrabold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subjects as $subject)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-4"><span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">{{ $subject->code }}</span></td>
                                <td class="py-3 pr-4 font-bold">{{ $subject->name }}</td>
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $subject->teaching_assignments_count }} kelas</td>
                                <td class="py-3">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.subjects.edit', $subject) }}"
                                           class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Edit</a>
                                        <form method="POST" action="{{ route('admin.subjects.destroy', $subject) }}"
                                              onsubmit="return confirm('Hapus mata pelajaran {{ $subject->name }}?')">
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