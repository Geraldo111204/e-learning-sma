@extends('layouts.app')

@section('title', $assignment->title)
@section('subtitle', $label)

@section('content')
    @include('assessment._alerts')

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 self-start">
            <span class="font-extrabold text-[12px] px-2.5 py-0.5 rounded-lg {{ $assignment->is_published ? 'bg-[#dcf8ee] text-[#05694c]' : 'bg-[#f4f6fb] text-[#6b7394]' }}">{{ $assignment->is_published ? 'Dipublikasikan' : 'Draf' }}</span>
            <p class="mt-3 text-[13px] text-[#6b7394] font-bold">Batas: {{ $assignment->deadline_at->format('d M Y H:i') }}</p>
            <div class="mt-3 text-[14.5px] whitespace-pre-line">{{ $assignment->instructions }}</div>

            @if ($assignment->attachment_path)
                <a href="{{ route('teacher.assignments.attachment', $assignment) }}" class="mt-3 inline-block text-[#5b4fe0] font-extrabold text-sm">Unduh lampiran: {{ \App\Support\StoredFile::name($assignment->attachment_path) }}</a>
            @endif

            <p class="mt-4 text-[13px] text-[#6b7394] font-bold">
                Terkumpul {{ $stats['submitted'] }} / {{ $stats['students'] }} | Dinilai {{ $stats['graded'] }}
            </p>

            <div class="mt-5 flex gap-2">
                <a href="{{ route('teacher.assignments.edit', $assignment) }}" class="rounded-[14px] px-4 py-2 font-extrabold text-sm bg-[#eeecff] text-[#5b4fe0]">Ubah</a>
                <a href="{{ route('teacher.assignments.index') }}" class="rounded-[14px] px-4 py-2 font-extrabold text-sm bg-[#f4f6fb] text-[#1f2540]">Kembali</a>
            </div>
        </div>

        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 lg:col-span-2 overflow-x-auto">
            <h3 class="font-extrabold mb-3">Pengumpulan siswa</h3>
            <table class="w-full text-left text-[14.5px]">
                <thead>
                    <tr class="text-[#6b7394] text-[13px] border-b border-[#e6e9f4]">
                        <th class="py-3 pr-3 font-extrabold w-10">No</th>
                        <th class="py-3 pr-3 font-extrabold">Nama</th>
                        <th class="py-3 pr-3 font-extrabold">Pengumpulan</th>
                        <th class="py-3 font-extrabold">Nilai dan catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $i => $row)
                        <tr class="border-b border-[#e6e9f4] last:border-0 align-top">
                            <td class="py-3 pr-3 text-[#6b7394]">{{ $i + 1 }}</td>
                            <td class="py-3 pr-3 font-bold">{{ $row->name }}</td>
                            <td class="py-3 pr-3">
                                @if ($row->submission_id)
                                    <div class="text-[13px]">{{ \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d M Y H:i') }}</div>
                                    <a href="{{ route('teacher.assignments.submissions.download', [$assignment, $row->submission_id]) }}" class="text-[#5b4fe0] font-extrabold text-[13px]">{{ \App\Support\StoredFile::name($row->file_path) }}</a>
                                    @if ($row->note)
                                        <div class="text-[12px] text-[#6b7394]">{{ $row->note }}</div>
                                    @endif
                                @else
                                    <span class="text-[#6b7394] text-[13px]">Belum mengumpulkan</span>
                                @endif
                            </td>
                            <td class="py-3">
                                @if ($row->submission_id)
                                    <form method="POST" action="{{ route('teacher.assignments.grade', [$assignment, $row->submission_id]) }}" class="flex flex-wrap items-center gap-2">
                                        @csrf
                                        @method('PUT')
                                        <input type="number" name="score" min="0" max="100" step="0.01" value="{{ $row->score }}" required
                                               class="w-24 rounded-lg border-2 border-[#e6e9f4] px-2 py-1.5 text-sm outline-none focus:border-[#5b4fe0]">
                                        <input type="text" name="feedback" value="{{ $row->feedback }}" placeholder="Catatan"
                                               class="w-44 rounded-lg border-2 border-[#e6e9f4] px-2 py-1.5 text-sm outline-none focus:border-[#5b4fe0]">
                                        <button type="submit" class="bg-[#5b4fe0] text-white font-extrabold text-[13px] px-3 py-1.5 rounded-lg cursor-pointer">Simpan</button>
                                    </form>
                                @else
                                    <span class="text-[#6b7394]">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-[#6b7394] font-bold">Belum ada siswa di kelas ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
