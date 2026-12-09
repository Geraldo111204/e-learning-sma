@extends('layouts.app')

@section('title', 'Hasil Quiz')
@section('subtitle', $quiz->title.' · '.$label)

@section('content')
    <a href="{{ route('teacher.quizzes.index') }}" class="btn btn-ghost btn-sm mb-4">&larr; Daftar quiz</a>

    <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat"><div class="stat-label">Sudah mengerjakan</div><div class="stat-value">{{ $stats['finished'] }} / {{ $stats['students'] }}</div></div>
        @foreach (['average' => 'Rata-rata', 'highest' => 'Tertinggi', 'lowest' => 'Terendah'] as $key => $text)
            <div class="stat"><div class="stat-label">{{ $text }}</div><div class="stat-value">{{ $stats[$key] === null ? '-' : number_format($stats[$key], 2) }}</div></div>
        @endforeach
    </div>

    <div class="card table-wrap">
        <table class="table">
            <thead><tr><th>No</th><th>Nama siswa</th><th>Status</th><th>Dikirim</th><th class="text-right">Nilai</th><th></th></tr></thead>
            <tbody>
                @forelse ($rows as $number => $row)
                    <tr>
                        <td class="text-muted">{{ $number + 1 }}</td>
                        <td class="font-semibold">{{ $row->name }}</td>
                        <td>
                            @if ($row->submitted_at && $row->score === null)
                                <span class="badge badge-warning">Menunggu nilai essay</span>
                            @elseif ($row->submitted_at)
                                <span class="badge badge-success">Selesai</span>
                            @elseif ($row->started_at)
                                <span class="badge badge-primary">Sedang mengerjakan</span>
                            @else
                                <span class="badge badge-muted">Belum mengerjakan</span>
                            @endif
                        </td>
                        <td class="text-muted">{{ $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d M Y H:i') : '-' }}</td>
                        <td class="text-right font-semibold">{{ $row->score !== null ? number_format((float) $row->score, 2) : '-' }}</td>
                        <td class="text-right">
                            @if ($hasEssay && $row->submitted_at)
                                <a href="{{ route('teacher.quizzes.review', [$quiz, $row->attempt_id]) }}" class="btn btn-soft btn-sm">Periksa essay</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
