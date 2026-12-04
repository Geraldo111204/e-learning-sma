@extends('layouts.app')

@section('title', 'Kelas ' . $classroom->name)
@section('subtitle', 'Tahun ajaran ' . $classroom->academicYear->name)

@section('content')
    <div class="grid gap-5 lg:grid-cols-3">
        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 lg:col-span-1 self-start">
            <h3 class="font-extrabold mb-3">Mapel yang kamu ajar</h3>
            <div class="space-y-2">
                @foreach ($mine as $assignment)
                    <div class="flex items-center gap-2">
                        <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">{{ $assignment->subject->code }}</span>
                        <span class="font-bold">{{ $assignment->subject->name }}</span>
                    </div>
                @endforeach
            </div>
            <a href="{{ route('guru.classes.index') }}"
               class="mt-5 inline-block rounded-[14px] px-4 py-2 font-extrabold text-sm bg-[#f4f6fb] text-[#1f2540]">Kembali</a>
        </div>

        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 lg:col-span-2">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-extrabold">Daftar siswa</h3>
                <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $students->count() }} siswa</span>
            </div>

            @if ($students->isEmpty())
                <p class="text-center text-[#6b7394] font-bold py-10">Belum ada siswa di kelas ini.</p>
            @else
                <table class="w-full text-left text-[14.5px]">
                    <thead>
                        <tr class="text-[#6b7394] text-[13px] border-b border-[#e6e9f4]">
                            <th class="py-3 pr-4 font-extrabold w-12">No</th>
                            <th class="py-3 pr-4 font-extrabold">Nama</th>
                            <th class="py-3 font-extrabold">Email</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $student)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-4 text-[#6b7394]">{{ $loop->iteration }}</td>
                                <td class="py-3 pr-4 font-bold">{{ $student->name }}</td>
                                <td class="py-3 text-[#6b7394]">{{ $student->email }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection