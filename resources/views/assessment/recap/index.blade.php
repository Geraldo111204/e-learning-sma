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
                <div>
                    <p class="text-sm text-muted">
                        Bobot:
                        @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
                            {{ $name }} {{ $book['weights'][$key] }}%@unless ($loop->last) &middot; @endunless
                        @endforeach
                    </p>
                    <p class="text-sm text-muted">
                        <b class="text-ink">KKM {{ $book['kkm'] }}</b> &middot; Predikat: {{ \App\Support\GradeCalculator::legend($book['kkm']) }}
                    </p>
                    <p class="hint">
                        @if ($book['zero_missing'])
                            Tugas dan quiz yang tidak dikerjakan dihitung 0.
                        @else
                            Tugas dan quiz yang tidak dikerjakan diabaikan dari rata-rata.
                        @endif
                        Nilai akhir "Belum lengkap" berarti masih ada komponen berbobot yang kosong.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('teacher.recap.export', $selected) }}" class="btn btn-ghost btn-sm">Ekspor CSV</a>
                    <a href="{{ route('teacher.recap.print', $selected) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Cetak</a>
                    @if ($running)
                        <a href="{{ route('teacher.weights.index') }}" class="btn btn-ghost btn-sm">Ubah bobot</a>
                    @endif
                </div>
            </div>

            @php $belowCount = $book['rows']->where('below_kkm', true)->count(); @endphp
            @if ($belowCount > 0)
                <p class="notice notice-warning">{{ $belowCount }} siswa memiliki nilai akhir di bawah KKM ({{ $book['kkm'] }}).</p>
            @endif

            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nama siswa</th><th class="text-right">Tugas</th><th class="text-right">Quiz</th><th>UTS</th><th>UAS</th><th class="text-right">Nilai akhir</th><th>Predikat</th></tr></thead>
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
                                <td class="text-right font-bold {{ $row['below_kkm'] ? 'text-[#c92a2f]' : '' }}">
                                    {{ $fmt($row['final']) }}
                                    @unless ($row['complete'])
                                        <span class="badge badge-warning ml-1">Belum lengkap</span>
                                    @endunless
                                </td>
                                <td>
                                    @if ($row['predicate'])
                                        <span class="badge {{ \App\Support\GradeCalculator::predicateBadge($row['predicate']) }}">{{ $row['predicate'] }}</span>
                                        @if ($row['below_kkm'])
                                            <span class="badge badge-danger ml-1">Di bawah KKM</span>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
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
