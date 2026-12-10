@php
    $fmt = fn ($value) => $value === null ? '-' : number_format((float) $value, 2);
    $below = $book['rows']->where('below_kkm', true)->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Rekap Nilai {{ $info['subject'] }} {{ $info['class'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; padding: 24px; font-size: 13px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .meta { margin: 0 0 12px; color: #444; line-height: 1.6; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #888; padding: 6px 8px; text-align: left; }
        th { background: #eee; }
        .num { text-align: right; }
        .low { color: #b00020; font-weight: bold; }
        .small { font-size: 11px; color: #555; margin-top: 10px; }
        .toolbar { margin-bottom: 16px; }
        .toolbar button, .toolbar a { font-size: 14px; padding: 6px 14px; margin-right: 8px; cursor: pointer; }
        .sign { margin-top: 36px; display: flex; justify-content: flex-end; }
        .sign div { width: 220px; text-align: center; }
        @page { margin: 14mm; }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" onclick="window.print()">Cetak</button>
        <a href="{{ route('teacher.recap.index', ['ta' => $assignment]) }}">Kembali ke rekap</a>
    </div>

    <h1>Rekap Nilai {{ $info['subject'] }} - Kelas {{ $info['class'] }}</h1>
    <p class="meta">
        Tahun ajaran {{ $info['year'] }}, semester {{ \App\Support\Period::label($info['semester']) }}<br>
        Guru: {{ $teacher }}<br>
        Bobot:
        @foreach (\App\Support\GradeCalculator::LABELS as $key => $name)
            {{ $name }} {{ $book['weights'][$key] }}%@unless ($loop->last), @endunless
        @endforeach
        <br>
        KKM {{ $book['kkm'] }} &middot; Predikat: {{ \App\Support\GradeCalculator::legend($book['kkm']) }}
    </p>

    <table>
        <thead>
            <tr>
                <th style="width:36px">No</th>
                <th>Nama siswa</th>
                <th class="num">Tugas</th>
                <th class="num">Quiz</th>
                <th class="num">UTS</th>
                <th class="num">UAS</th>
                <th class="num">Nilai akhir</th>
                <th>Predikat</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($book['rows'] as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ $fmt($row['scores']['assignment']) }}</td>
                    <td class="num">{{ $fmt($row['scores']['quiz']) }}</td>
                    <td class="num">{{ $fmt($row['scores']['uts']) }}</td>
                    <td class="num">{{ $fmt($row['scores']['uas']) }}</td>
                    <td class="num {{ $row['below_kkm'] ? 'low' : '' }}">{{ $fmt($row['final']) }}</td>
                    <td>{{ $row['predicate'] ?? '-' }}</td>
                    <td>
                        @if ($row['final'] === null)
                            -
                        @elseif ($row['below_kkm'])
                            <span class="low">Di bawah KKM</span>
                        @else
                            Tuntas
                        @endif
                        @unless ($row['complete'])
                            (belum lengkap)
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="9">Belum ada siswa di kelas ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="small">
        {{ $book['rows']->count() }} siswa &middot; {{ $below }} di bawah KKM.
        @if ($book['zero_missing'])
            Tugas dan quiz yang tidak dikerjakan dihitung 0.
        @else
            Tugas dan quiz yang tidak dikerjakan diabaikan dari rata-rata.
        @endif
        Dicetak {{ $printedAt->format('d M Y H:i') }}.
    </p>

    <div class="sign">
        <div>
            Guru mata pelajaran,<br><br><br><br>
            ( {{ $teacher }} )
        </div>
    </div>
</body>
</html>
