@extends('assessment.layout')

@section('title', 'Nilai Saya')

@section('assessment_content')
    @include('assessment._alerts')

    @forelse ($subjects as $subject)
        <div class="mb-6 rounded border bg-white p-4">
            <div class="mb-2 flex items-center justify-between gap-3">
                <h2 class="font-semibold">{{ $subject['name'] }}</h2>
                <span class="text-sm text-gray-600">Rata-rata ujian: <strong>{{ number_format($subject['average'], 2) }}</strong></span>
            </div>

            <table class="w-full text-left text-sm">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="p-2">Ujian</th>
                        <th class="p-2">Dikirim</th>
                        <th class="p-2 text-right">Nilai</th>
                        <th class="p-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($subject['items'] as $item)
                        <tr class="border-t">
                            <td class="p-2">{{ $item->title }}</td>
                            <td class="p-2">{{ \Illuminate\Support\Carbon::parse($item->submitted_at)->format('d M Y H:i') }}</td>
                            <td class="p-2 text-right font-semibold">{{ number_format((float) $item->score, 2) }}</td>
                            <td class="p-2 text-right">
                                <a href="{{ route('student.quizzes.result', $item->quiz_id) }}" class="text-blue-600">Lihat</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p class="text-gray-600">Belum ada ujian yang kamu kerjakan.</p>
    @endforelse
@endsection