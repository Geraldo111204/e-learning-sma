@extends('layouts.app')

@section('title', $assignment->title)
@section('subtitle', $label)

@section('content')
    @include('assessment._alerts')

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="card self-start">
            <span class="font-bold text-[12px] px-2.5 py-0.5 rounded-lg {{ $assignment->is_published ? 'bg-[#dcf8ee] text-[#05694c]' : 'bg-[#f4f6fb] text-muted' }}">{{ $assignment->is_published ? 'Dipublikasikan' : 'Draf' }}</span>
            <p class="mt-3 text-[13px] text-muted font-bold">Batas: {{ $assignment->deadline_at->format('d M Y H:i') }}</p>
            <div class="mt-3 text-[14.5px] whitespace-pre-line">{{ $assignment->instructions }}</div>

            @if ($assignment->attachment_path)
                <a href="{{ route('teacher.assignments.attachment', $assignment) }}" class="mt-3 inline-block text-brand font-bold text-sm">Unduh lampiran: {{ \App\Support\StoredFile::name($assignment->attachment_path) }}</a>
            @endif

            <p class="mt-4 text-[13px] text-muted font-bold">
                Terkumpul {{ $stats['submitted'] }} / {{ $stats['students'] }} | Dinilai {{ $stats['graded'] }}
            </p>

            <div class="mt-5 flex gap-2">
                <a href="{{ route('teacher.assignments.edit', $assignment) }}" class="btn btn-soft">Ubah</a>
                <a href="{{ route('teacher.assignments.index') }}" class="btn btn-ghost">Kembali</a>
            </div>
        </div>

        <div class="card lg:col-span-2 overflow-x-auto">
            <h3 class="font-bold mb-3">Pengumpulan siswa</h3>
            <table class="table">
                <thead>
                    <tr>
                        <th class="w-10">No</th>
                        <th>Nama</th>
                        <th>Pengumpulan</th>
                        <th>Nilai dan catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $i => $row)
                        <tr>
                            <td class="text-muted">{{ $i + 1 }}</td>
                            <td class="font-semibold">{{ $row->name }}</td>
                            <td>
                                @if ($row->submission_id)
                                    <div class="text-[13px]">{{ \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d M Y H:i') }}</div>
                                    <a href="{{ route('teacher.assignments.submissions.download', [$assignment, $row->submission_id]) }}" class="text-brand font-bold text-[13px]">{{ \App\Support\StoredFile::name($row->file_path) }}</a>
                                    @if ($row->note)
                                        <div class="text-[12px] text-muted">{{ $row->note }}</div>
                                    @endif
                                @else
                                    <span class="text-muted text-[13px]">Belum mengumpulkan</span>
                                @endif
                            </td>
                            <td>
                                @if ($row->submission_id)
                                    <form method="POST" action="{{ route('teacher.assignments.grade', [$assignment, $row->submission_id]) }}" class="flex flex-wrap items-center gap-2">
                                        @csrf
                                        @method('PUT')
                                        <input type="number" name="score" min="0" max="100" step="0.01" value="{{ $row->score }}" required
                                               class="input !w-24">
                                        <input type="text" name="feedback" value="{{ $row->feedback }}" placeholder="Catatan"
                                               class="input !w-44">
                                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                    </form>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-muted font-bold">Belum ada siswa di kelas ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
