@extends('layouts.app')

@section('title', 'Kelas ' . $classroom->name)
@section('subtitle', 'Tahun ajaran ' . $classroom->academicYear->name)

@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 self-start">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-extrabold">Mata pelajaran</h3>
                <a href="{{ route('siswa.classes.index') }}"
                   class="rounded-[14px] px-4 py-2 font-extrabold text-sm bg-[#f4f6fb] text-[#1f2540]">Kembali</a>
            </div>

            @if ($assignments->isEmpty())
                <p class="text-center text-[#6b7394] font-bold py-10">Belum ada mata pelajaran di kelas ini.</p>
            @else
                <table class="w-full text-left text-[14.5px]">
                    <tbody>
                        @foreach ($assignments as $assignment)
                            <tr class="border-b border-[#e6e9f4] last:border-0">
                                <td class="py-3 pr-3">
                                    <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-2.5 py-0.5 rounded-lg">{{ $assignment->subject->code }}</span>
                                    <span class="ml-1 font-bold">{{ $assignment->subject->name }}</span>
                                </td>
                                <td class="py-3 text-right text-[#6b7394]">{{ $assignment->teacher->name }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-extrabold">Teman sekelas</h3>
                <span class="bg-[#eeecff] text-[#5b4fe0] font-extrabold text-[13px] px-3 py-1 rounded-full">{{ $classmates->count() }} siswa</span>
            </div>
            <ul class="divide-y divide-[#e6e9f4]">
                @foreach ($classmates as $mate)
                    <li class="py-2.5 font-bold">
                        {{ $mate->name }}
                        @if ($mate->id === $studentId)
                            <span class="ml-1 bg-[#dcf8ee] text-[#05694c] font-extrabold text-[11px] px-2 py-0.5 rounded-lg">Kamu</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endsection