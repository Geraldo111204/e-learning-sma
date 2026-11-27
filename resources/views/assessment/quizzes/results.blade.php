@extends('assessment.layout')

@section('title', 'Hasil Ujian')

@section('assessment_content')
    @include('assessment._alerts')

    <a href="{{ route('teacher.quizzes.index') }}" class="text-sm text-blue-600">&larr; Kembali ke daftar ujian</a>
    <h1 class="mt-4 text-2xl font-semibold">Hasil: {{ $quiz->title }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $label }}</p>

    <div class="mb-4 grid gap-3 sm:grid-cols-4">
        <div class="rounded border bg-white p-3">
            <p class="text-xs text-gray-500">Sudah mengerjakan</p>
            <p class="text-xl font-semibold">{{ $stats['finished'] }} / {{ $stats['students'] }}</p>
        </div>
        <div class="rounded border bg-white p-3">
            <p class="text-xs text-gray-500">Rata-rata</p>
            <p class="text-xl font-semibold">{{ $stats['average'] === null ? '-' : number_format($stats['average'], 2) }}</p>
        </div>
        <div class="rounded border bg-white p-3">
            <p class="text-xs text-gray-500">Tertinggi</p>
            <p class="text-xl font-semibold">{{ $stats['highest'] === null ? '-' : number_format($stats['highest'], 2) }}</p>
        </div>
        <div class="rounded border bg-white p-3">
            <p class="text-xs text-gray-500">Terendah</p>
            <p class="text-xl font-semibold">{{ $stats['lowest'] === null ? '-' : number_format($stats['lowest'], 2) }}</p>
        </div>
    </div>

    <div class="overflow-x-auto rounded border bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-100">
                <tr>
                    <th class="p-3">No</th>
                    <th class="p-3">Nama siswa</th>
                    <th class="p-3">Status</th>
                    <th class="p-3">Dikirim</th>
                    <th class="p-3 text-right">Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $number => $row)
                    <tr class="border-t">
                        <td class="p-3">{{ $number + 1 }}</td>
                        <td class="p-3">{{ $row->name }}</td>
                        <td class="p-3">
                            @if ($row->submitted_at)
                                Selesai
                            @elseif ($row->started_at)
                                Belum dikirim
                            @else
                                Belum mengerjakan
                            @endif
                        </td>
                        <td class="p-3">{{ $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at)->format('d M Y H:i') : '-' }}</td>
                        <td class="p-3 text-right">{{ $row->submitted_at ? number_format((float) $row->score, 2) : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-3 text-gray-600">Belum ada siswa di kelas ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection