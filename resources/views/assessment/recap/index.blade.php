@extends('assessment.layout')

@section('title', 'Rekap Nilai')

@section('assessment_content')
    @include('assessment._alerts')

    @php $fmt = fn ($value) => $value === null ? '-' : number_format($value, 2); @endphp

    <p class="mb-4 text-sm text-gray-600">
        Rata-rata ujian dihitung dari ujian yang sudah dikerjakan siswa. Nilai tugas dan nilai akhir terisi setelah modul tugas tersedia.
    </p>

    @forelse ($recaps as $recap)
        <div class="mb-6 rounded border bg-white p-4">
            <h2 class="font-semibold">{{ $recap['label'] }}</h2>
            <p class="mb-3 text-sm text-gray-600">
                Bobot: tugas {{ $recap['weight']['assignment'] }}% | ujian {{ $recap['weight']['quiz'] }}%
                @unless ($recap['weight']['saved'])
                    (belum disimpan, usulan awal)
                @endunless
            </p>

            @if ($recap['quizzes']->isEmpty())
                <p class="text-sm text-gray-600">Belum ada ujian yang dipublikasikan.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="p-2">Nama siswa</th>
                                @foreach ($recap['quizzes'] as $quiz)
                                    <th class="p-2 text-right">{{ $quiz->title }}</th>
                                @endforeach
                                <th class="p-2 text-right">Rata-rata ujian</th>
                                <th class="p-2 text-right">Nilai tugas</th>
                                <th class="p-2 text-right">Nilai akhir</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recap['rows'] as $row)
                                <tr class="border-t">
                                    <td class="p-2">{{ $row['name'] }}</td>
                                    @foreach ($recap['quizzes'] as $quiz)
                                        <td class="p-2 text-right">{{ $fmt($row['scores'][$quiz->id] ?? null) }}</td>
                                    @endforeach
                                    <td class="p-2 text-right font-semibold">{{ $fmt($row['quiz_average']) }}</td>
                                    <td class="p-2 text-right">{{ $fmt($row['assignment_average']) }}</td>
                                    <td class="p-2 text-right font-semibold">{{ $fmt($row['final']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ $recap['quizzes']->count() + 4 }}" class="p-2 text-gray-600">Belum ada siswa di kelas ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @empty
        <p class="text-gray-600">Kamu belum ditugaskan mengajar di kelas mana pun.</p>
    @endforelse
@endsection