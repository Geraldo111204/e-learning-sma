@extends('layouts.app')

@section('title', 'Rekap Nilai')
@section('subtitle', 'Isi UTS dan UAS di sini. Nilai tugas dan quiz masuk otomatis.')

@section('content')
    @php $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2); @endphp

    @include('assessment.partials.period')

    @if (! $selected)
        <div class="card"><p class="empty">Kamu belum punya penugasan mengajar.</p></div>
    @else
        <div class="mb-4 flex gap-1 overflow-x-auto">
            @foreach ($labels as $id => $label)
                <a href="{{ route('teacher.recap.index', ['period' => $period, 'ta' => $id]) }}" class="tab {{ $id === $selected ? 'tab-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <form method="POST" action="{{ route('teacher.recap.exams', $selected) }}" class="card">
            @csrf
            @method('PUT')
            <div class="card-head">
                <p class="text-sm text-muted">
                    Bobot:
                    @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                        {{ $name }} {{ $book['weights'][$key] }}%{{ $loop->last ? '' : ' · ' }}
                    @endforeach
                </p>
                @if ($running)
                    <a href="{{ route('teacher.weights.index') }}" class="btn btn-ghost btn-sm">Ubah bobot</a>
                @endif
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th class="text-right">Tugas</th><th class="text-right">Quiz</th><th>UTS</th><th>UAS</th><th class="text-right">Nilai akhir</th></tr></thead>
                    <tbody>
                        @forelse ($book['rows'] as $row)
                            <tr>
                                <td class="font-semibold">{{ $row['name'] }}</td>
                                <td class="text-right">{{ $fmt($row['scores']['assignment']) }}</td>
                                <td class="text-right">{{ $fmt($row['scores']['quiz']) }}</td>
                                @foreach (['uts', 'uas'] as $exam)
                                    <td>
                                        @if ($running)
                                            <input type="number" name="{{ $exam }}[{{ $row['id'] }}]" min="0" max="100" step="0.01"
                                                   value="{{ old($exam.'.'.$row['id'], $row['scores'][$exam]) }}" class="input !w-24 !py-1.5"
                                                   aria-label="{{ strtoupper($exam) }} {{ $row['name'] }}">
                                        @else
                                            {{ $fmt($row['scores'][$exam]) }}
                                        @endif
                                    </td>
                                @endforeach
                                <td class="text-right font-bold">{{ $fmt($row['final']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($running && $book['rows']->isNotEmpty())
                <button type="submit" class="btn btn-primary mt-4">Simpan UTS dan UAS</button>
            @endif
        </form>
    @endif
@endsection
