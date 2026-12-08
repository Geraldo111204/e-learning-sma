@extends('assessment.layout')

@section('title', 'Nilai Saya')

@section('assessment_content')
    @include('assessment._alerts')

    @php $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2); @endphp

    <p class="mb-4 text-sm text-gray-600">
        Nilai akhir = (rata-rata tugas x bobot tugas) + (rata-rata ujian x bobot ujian).
        Hanya tugas yang sudah dinilai dan ujian yang sudah dikerjakan yang dihitung.
    </p>

    @forelse ($subjects as $subject)
        <div class="mb-6 rounded border bg-white p-4">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ $subject['label'] }}</h2>
                <span class="text-sm text-gray-600">
                    Bobot tugas {{ $subject['weight']['assignment'] }}% | ujian {{ $subject['weight']['quiz'] }}%
                    | Nilai akhir: <strong>{{ $fmt($subject['final']) }}</strong>
                </span>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <p class="mb-1 text-sm font-medium">Tugas (rata-rata {{ $fmt($subject['assignment_average']) }})</p>
                    <table class="w-full text-left text-sm">
                        <tbody>
                            @forelse ($subject['tasks'] as $item)
                                <tr class="border-t">
                                    <td class="p-2">{{ $item->title }}</td>
                                    <td class="p-2 text-right font-semibold">{{ $fmt($item->score) }}</td>
                                    <td class="p-2 text-right"><a href="{{ route('student.assignments.show', $item->assignment_id) }}" class="text-blue-600">Lihat</a></td>
                                </tr>
                            @empty
                                <tr><td class="p-2 text-gray-500">Belum ada tugas yang dinilai.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div>
                    <p class="mb-1 text-sm font-medium">Ujian (rata-rata {{ $fmt($subject['quiz_average']) }})</p>
                    <table class="w-full text-left text-sm">
                        <tbody>
                            @forelse ($subject['quizzes'] as $item)
                                <tr class="border-t">
                                    <td class="p-2">{{ $item->title }}</td>
                                    <td class="p-2 text-right font-semibold">{{ $fmt($item->score) }}</td>
                                    <td class="p-2 text-right"><a href="{{ route('student.quizzes.result', $item->quiz_id) }}" class="text-blue-600">Lihat</a></td>
                                </tr>
                            @empty
                                <tr><td class="p-2 text-gray-500">Belum ada ujian yang dikerjakan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @empty
        <p class="text-gray-600">Kamu belum terdaftar di kelas mana pun.</p>
    @endforelse
@endsection
