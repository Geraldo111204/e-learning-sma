@extends('layouts.app')

@section('title', $assignment->title)
@section('subtitle', $label)

@section('content')
    @include('assessment._alerts')

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="card self-start">
            <p class="text-[13px] text-muted font-bold">Batas: {{ $assignment->deadline_at->format('d M Y H:i') }}</p>
            <div class="mt-3 text-[14.5px] whitespace-pre-line">{{ $assignment->instructions }}</div>
            @if ($assignment->attachment_path)
                <a href="{{ route('student.assignments.attachment', $assignment) }}" class="mt-3 inline-block text-brand font-bold text-sm">Unduh lampiran: {{ \App\Support\StoredFile::name($assignment->attachment_path) }}</a>
            @endif
            <div class="mt-5">
                <a href="{{ route('student.assignments.index') }}" class="btn btn-ghost">Kembali</a>
            </div>
        </div>

        <div class="card">
            <h3 class="font-bold mb-3">Pengumpulanmu</h3>

            @if ($submission)
                <p class="text-[13px] text-muted font-bold">Dikumpulkan {{ $submission->submitted_at->format('d M Y H:i') }}</p>
                <a href="{{ route('student.assignments.myfile', $assignment) }}" class="text-brand font-bold text-sm">{{ \App\Support\StoredFile::name($submission->file_path) }}</a>
                @if ($submission->note)
                    <p class="text-[13px] text-muted mt-1">Catatan: {{ $submission->note }}</p>
                @endif

                @if ($submission->graded_at)
                    <div class="mt-4 rounded-xl bg-[#dcf8ee] text-[#05694c] p-4">
                        <div class="font-bold">Nilai: {{ number_format((float) $submission->score, 2) }}</div>
                        @if ($submission->feedback)
                            <div class="text-sm mt-1">{{ $submission->feedback }}</div>
                        @endif
                    </div>
                @else
                    <p class="mt-3 text-[13px] text-muted font-bold">Belum dinilai.</p>
                @endif
            @else
                <p class="text-[13px] text-muted font-bold">Kamu belum mengumpulkan tugas ini.</p>
            @endif

            @if ($open && ! ($submission && $submission->graded_at))
                <form method="POST" action="{{ route('student.assignments.submit', $assignment) }}" enctype="multipart/form-data" class="mt-5 space-y-3">
                    @csrf
                    <div>
                        <label for="file" class="label">Berkas jawaban (maks 10 MB)</label>
                        <input id="file" name="file" type="file" {{ $submission ? '' : 'required' }}
                               class="input">
                        @if ($submission)
                            <p class="text-[12px] text-muted mt-1">Kosongkan bila tidak ingin mengganti berkas.</p>
                        @endif
                    </div>
                    <div>
                        <label for="note" class="label">Catatan (opsional)</label>
                        <textarea id="note" name="note" rows="3"
                                  class="input">{{ old('note', $submission?->note) }}</textarea>
                    </div>
                    <button type="submit"
                            class="btn btn-primary w-full">{{ $submission ? 'Kirim Ulang' : 'Kumpulkan' }}</button>
                </form>
            @else
                <p class="mt-4 text-sm font-bold text-muted">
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
