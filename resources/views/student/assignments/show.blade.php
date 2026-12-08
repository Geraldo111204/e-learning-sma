@extends('layouts.app')

@section('title', $assignment->title)
@section('subtitle', $label)

@section('content')
    @include('assessment._alerts')

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6 self-start">
            <p class="text-[13px] text-[#6b7394] font-bold">Batas: {{ $assignment->deadline_at->format('d M Y H:i') }}</p>
            <div class="mt-3 text-[14.5px] whitespace-pre-line">{{ $assignment->instructions }}</div>
            @if ($assignment->attachment_path)
                <a href="{{ route('student.assignments.attachment', $assignment) }}" class="mt-3 inline-block text-[#5b4fe0] font-extrabold text-sm">Unduh lampiran: {{ \App\Support\StoredFile::name($assignment->attachment_path) }}</a>
            @endif
            <div class="mt-5">
                <a href="{{ route('student.assignments.index') }}" class="rounded-[14px] px-4 py-2 font-extrabold text-sm bg-[#f4f6fb] text-[#1f2540]">Kembali</a>
            </div>
        </div>

        <div class="bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-6">
            <h3 class="font-extrabold mb-3">Pengumpulanmu</h3>

            @if ($submission)
                <p class="text-[13px] text-[#6b7394] font-bold">Dikumpulkan {{ $submission->submitted_at->format('d M Y H:i') }}</p>
                <a href="{{ route('student.assignments.myfile', $assignment) }}" class="text-[#5b4fe0] font-extrabold text-sm">{{ \App\Support\StoredFile::name($submission->file_path) }}</a>
                @if ($submission->note)
                    <p class="text-[13px] text-[#6b7394] mt-1">Catatan: {{ $submission->note }}</p>
                @endif

                @if ($submission->graded_at)
                    <div class="mt-4 rounded-xl bg-[#dcf8ee] text-[#05694c] p-4">
                        <div class="font-extrabold">Nilai: {{ number_format((float) $submission->score, 2) }}</div>
                        @if ($submission->feedback)
                            <div class="text-sm mt-1">{{ $submission->feedback }}</div>
                        @endif
                    </div>
                @else
                    <p class="mt-3 text-[13px] text-[#6b7394] font-bold">Belum dinilai.</p>
                @endif
            @else
                <p class="text-[13px] text-[#6b7394] font-bold">Kamu belum mengumpulkan tugas ini.</p>
            @endif

            @if ($open && ! ($submission && $submission->graded_at))
                <form method="POST" action="{{ route('student.assignments.submit', $assignment) }}" enctype="multipart/form-data" class="mt-5 space-y-3">
                    @csrf
                    <div>
                        <label for="file" class="block text-[13.5px] font-extrabold mb-1">Berkas jawaban (maks 10 MB)</label>
                        <input id="file" name="file" type="file" {{ $submission ? '' : 'required' }}
                               class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 bg-white">
                        @if ($submission)
                            <p class="text-[12px] text-[#6b7394] mt-1">Kosongkan bila tidak ingin mengganti berkas.</p>
                        @endif
                    </div>
                    <div>
                        <label for="note" class="block text-[13.5px] font-extrabold mb-1">Catatan (opsional)</label>
                        <textarea id="note" name="note" rows="3"
                                  class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">{{ old('note', $submission?->note) }}</textarea>
                    </div>
                    <button type="submit"
                            class="w-full rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] cursor-pointer">{{ $submission ? 'Kirim Ulang' : 'Kumpulkan' }}</button>
                </form>
            @else
                <p class="mt-4 text-sm font-bold text-[#6b7394]">
                    @if ($submission && $submission->graded_at)
                        Tugas sudah dinilai, jawaban tidak bisa diubah.
                    @else
                        Batas waktu pengumpulan sudah lewat.
                    @endif
                </p>
            @endif
        </div>
    </div>
@endsection
