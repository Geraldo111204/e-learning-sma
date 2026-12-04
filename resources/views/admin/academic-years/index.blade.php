@extends('layouts.app')

@section('title', 'Tahun Ajaran')
@section('subtitle', 'Hanya satu tahun ajaran yang boleh aktif.')

@section('content')
    <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
            <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $years->count() }} tahun ajaran</span>
            <a href="{{ route('admin.academic-years.create') }}"
               class="rounded-[14px] px-4 py-2.5 font-extrabold text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]">+ Tambah</a>
        </div>

        @if ($years->isEmpty())
            <p class="text-center text-[#6b7394] font-bold py-12">Belum ada tahun ajaran.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[14.5px]">
                    <thead>
                        <tr class="text-[#6b7394] text-[13px] border-b border-[#e6e9f4]">
                            <th class="py-3 pr-4 font-extrabold">Tahun ajaran</th>
                            <th class="py-3 pr-4 font-extrabold">Periode</th>
                            <th class="py-3 pr-4 font-extrabold">Kelas</th>
                            <th class="py-3 pr-4 font-extrabold">Status</th>
                            <th class="py-3 font-extrabold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($years as $year)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-4 font-bold">{{ $year->name }}</td>
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $year->start_date->format('d/m/Y') }} - {{ $year->end_date->format('d/m/Y') }}</td>
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $year->classrooms_count }} kelas</td>
                                <td class="py-3 pr-4">
                                    @if ($year->is_active)
                                        <span class="bg-[#dcf8ee] text-[#05694c] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">Aktif</span>
                                    @else
                                        <span class="bg-[#f4f6fb] text-[#6b7394] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="py-3">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('admin.academic-years.edit', $year) }}"
                                           class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3.5 py-2 rounded-[10px]">Edit</a>
                                        <form method="POST" action="{{ route('admin.academic-years.destroy', $year) }}"
                                              onsubmit="return confirm('Hapus tahun ajaran {{ $year->name }}?')">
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