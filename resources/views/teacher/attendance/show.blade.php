@extends('layouts.app')

@section('title', 'Presensi Pertemuan '.$session->meeting_number)
@section('subtitle', $label)

@push('styles')
<style>
    .radar { position: relative; overflow: hidden; border-radius: 1rem; color: #fff; background: radial-gradient(circle at 50% 0%, #2a2f66, #171a33 70%); }
    .radar-stage { position: relative; display: grid; place-items: center; height: 290px; overflow: hidden; }
    .radar-ring { position: absolute; width: 90px; height: 90px; border-radius: 50%; border: 2px solid rgba(110,231,183,.55); opacity: 0; animation: radar-out 3.6s ease-out infinite; }
    .radar-ring:nth-child(2) { animation-delay: 1.2s; } .radar-ring:nth-child(3) { animation-delay: 2.4s; }
    .radar-grid { position: absolute; width: 260px; height: 260px; border-radius: 50%; border: 1px dashed rgba(255,255,255,.16); }
    .radar-grid.g2 { width: 170px; height: 170px; }
    .radar-sweep { position: absolute; width: 260px; height: 260px; border-radius: 50%; background: conic-gradient(from 0deg, rgba(110,231,183,.0) 0deg, rgba(110,231,183,.35) 70deg, rgba(110,231,183,0) 71deg); animation: radar-spin 3.2s linear infinite; }
    .radar-core { position: relative; z-index: 2; width: 130px; height: 130px; border-radius: 50%; display: flex; flex-direction: column; align-items: center; justify-content: center;
        background: radial-gradient(circle at 30% 25%, #6ee7b7, #10b981 60%, #047857); box-shadow: 0 0 40px rgba(16,185,129,.55); transition: transform .3s; }
    .radar-core.pulse { animation: core-pulse .5s ease; }
    .radar-core b { font-size: 2.1rem; line-height: 1; } .radar-core span { font-size: .78rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    .radar-closed .radar-ring, .radar-closed .radar-sweep { display: none; }
    .bubbles { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; padding: 0 1rem 1.5rem; }
    .bub { width: 92px; height: 92px; border-radius: 50%; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: .4rem; font-size: .72rem; font-weight: 600; line-height: 1.15; transition: all .4s; }
    .bub.wait { background: rgba(255,255,255,.06); border: 1px dashed rgba(255,255,255,.28); color: rgba(255,255,255,.65); }
    .bub.wait i { font-style: normal; font-size: .62rem; font-weight: 500; opacity: .8; margin-top: .15rem; }
    .bub.ok { background: radial-gradient(circle at 30% 25%, #6ee7b7, #10b981 60%, #047857); color: #fff; box-shadow: 0 6px 20px rgba(16,185,129,.4); }
    .bub.ok b { font-size: .8rem; margin-top: .1rem; letter-spacing: .03em; }
    .bub.ok small { font-size: .6rem; opacity: .85; font-weight: 500; }
    .bub.other { background: rgba(250,204,21,.2); border: 1px solid rgba(250,204,21,.6); color: #fde68a; }
    .bub.pop { animation: bub-pop .8s cubic-bezier(.2,1.5,.4,1); }
    @keyframes radar-out { 0% { transform: scale(.6); opacity: .8; } 100% { transform: scale(3.2); opacity: 0; } }
    @keyframes radar-spin { to { transform: rotate(360deg); } }
    @keyframes core-pulse { 0% { transform: scale(1); } 40% { transform: scale(1.18); } 100% { transform: scale(1); } }
    @keyframes bub-pop { 0% { transform: scale(.1) translateY(60px); opacity: 0; } 60% { transform: scale(1.3); opacity: 1; } 100% { transform: scale(1); } }
    @media (prefers-reduced-motion: reduce) { .radar-ring, .radar-sweep, .bub.pop, .radar-core.pulse { animation: none; } }
</style>
@endpush

@section('content')
    @php
        $statuses = \App\Support\AttendanceStats::STATUSES;
        $badges = \App\Support\AttendanceStats::BADGES;
        $live = $session->opened_at !== null && ! $session->is_closed;
        $mandiri = $session->mode !== 'manual';
        $self = $session->opened_at !== null;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('teacher.attendance.index', ['ta' => $session->teaching_assignment_id]) }}" class="btn btn-ghost btn-sm">&larr; Daftar pertemuan</a>
        <span class="flex items-center gap-2">
            <span class="badge badge-muted">{{ \App\Models\AttendanceSession::MODES[$session->mode] ?? $session->mode }}</span>
            <span class="badge {{ $session->is_closed ? 'badge-success' : 'badge-warning' }}">{{ $session->is_closed ? 'Ditutup '.$session->closed_at->format('d M Y H:i') : ($live ? 'Sedang dibuka' : 'Belum dibuka') }}</span>
        </span>
    </div>

    @if ($session->is_closed)
        <div class="notice notice-warning">Presensi sudah ditutup. Siswa tidak bisa presensi lagi. Perubahan hanya bisa dilakukan admin lewat koreksi bercatatan audit.</div>
    @endif

    @if ($mandiri && $editable && ! $live)
        {{-- Belum dibuka: satu tombol saja --}}
        <div class="card text-center">
            <p class="text-sm text-muted">{{ $session->meeting_date->format('d M Y') }}@if ($session->topic) &middot; {{ $session->topic }}@endif</p>
            <h2 class="mt-2 text-xl font-extrabold">Buka presensi untuk siswa</h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-muted">
                @if ($session->mode === 'offline')
                    Siswa hanya bisa presensi bila berada dalam radius {{ config('attendance.radius_m') }} m dari sekolah.
                @else
                    Siswa bisa presensi dari mana saja.
                @endif
                Setelah dibuka, siswa presensi sendiri dan tidak ada isian manual. Tutup presensi bila sudah selesai.
            </p>
            <form method="POST" action="{{ route('teacher.attendance.open', $session) }}" class="mt-5">
                @csrf
                <button class="btn btn-primary !px-8 !py-3 text-base">Buka Presensi</button>
            </form>
            <div class="mt-4 flex flex-wrap justify-center gap-2">
                <form method="POST" action="{{ route('teacher.attendance.manual', $session) }}" data-confirm="Ubah sesi ini menjadi presensi manual (diisi guru)?">
                    @csrf
                    <button class="btn btn-ghost btn-sm">Isi manual saja</button>
                </form>
                <form method="POST" action="{{ route('teacher.attendance.destroy', $session) }}" data-confirm="Hapus sesi presensi ini?">
                    @csrf @method('DELETE')
                    <button class="btn btn-ghost btn-sm">Hapus sesi</button>
                </form>
            </div>
        </div>
    @elseif ($live && $editable)
        {{-- Sedang dibuka: radar langsung --}}
        <div class="radar" id="radar">
            <div class="flex flex-wrap items-start justify-between gap-2 px-5 pt-4 text-xs text-white/70">
                <div>
                    <div class="text-sm font-bold text-white">Pertemuan {{ $session->meeting_number }}@if ($session->topic) &middot; {{ $session->topic }}@endif</div>
                    <div>{{ $session->mode === 'offline' ? 'Menunggu siswa dalam radius '.config('attendance.radius_m').' m dari sekolah' : 'Menunggu siswa presensi dari mana saja' }}</div>
                </div>
                <div class="flex items-center gap-2 font-semibold text-emerald-300"><span class="h-2 w-2 animate-pulse rounded-full bg-emerald-400"></span>LANGSUNG</div>
            </div>
            <div class="radar-stage">
                <div class="radar-grid"></div><div class="radar-grid g2"></div>
                <div class="radar-sweep"></div>
                <div class="radar-ring"></div><div class="radar-ring"></div><div class="radar-ring"></div>
                <div class="radar-core" id="core"><b id="count">0/0</b><span>Hadir</span></div>
            </div>
            <div class="bubbles" id="bubbles"></div>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted">Yang belum presensi otomatis dicatat Alpa saat presensi ditutup.</p>
            <form method="POST" action="{{ route('teacher.attendance.close', $session) }}" data-confirm="Tutup presensi sekarang? Siswa yang belum presensi dicatat Alpa dan tidak bisa presensi lagi.">
                @csrf
                <button class="btn btn-danger">Tutup Presensi</button>
            </form>
        </div>

        <script>
            (function () {
                var url = @json(route('teacher.attendance.live', $session));
                var bubbles = document.getElementById('bubbles');
                var count = document.getElementById('count');
                var core = document.getElementById('core');
                var seen = null;
                var labels = @json($statuses);

                function render(data) {
                    count.textContent = data.present + '/' + data.total;
                    if (data.closed) { location.reload(); return; }
                    var firstLoad = seen === null;
                    seen = seen || {};
                    var arrived = false;
                    bubbles.innerHTML = '';
                    data.students.forEach(function (s) {
                        var el = document.createElement('div');
                        var name = document.createElement('span');
                        name.textContent = s.name;
                        if (s.status === 'H') {
                            el.className = 'bub ok';
                            var b = document.createElement('b'); b.textContent = 'Hadir';
                            var sm = document.createElement('small'); sm.textContent = (s.time || '') + (s.distance !== null && s.distance !== undefined ? ' · ' + s.distance + ' m' : '');
                            el.appendChild(name); el.appendChild(b); el.appendChild(sm);
                            if (!firstLoad && !seen[s.id]) { el.className += ' pop'; arrived = true; }
                            seen[s.id] = true;
                        } else if (s.status) {
                            el.className = 'bub other';
                            var o = document.createElement('i'); o.style.fontStyle = 'normal'; o.textContent = labels[s.status] || s.status;
                            el.appendChild(name); el.appendChild(o);
                            seen[s.id] = true;
                        } else {
                            el.className = 'bub wait';
                            var w = document.createElement('i'); w.textContent = 'Belum presensi';
                            el.appendChild(name); el.appendChild(w);
                        }
                        bubbles.appendChild(el);
                    });
                    if (arrived) { core.classList.remove('pulse'); void core.offsetWidth; core.classList.add('pulse'); }
                }

                function tick() {
                    fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then(function (r) { return r.ok ? r.json() : null; })
                        .then(function (d) { if (d) render(d); })
                        .catch(function () {});
                }
                tick();
                setInterval(tick, 2500);
            })();
        </script>
    @else
    @if ($editable && ! $mandiri)
        <form method="POST" action="{{ route('teacher.attendance.save', $session) }}" class="card">
            @csrf
            @method('PUT')

            <div class="grid gap-4 sm:grid-cols-3">
                <label class="label">Tanggal<input type="date" name="meeting_date" value="{{ old('meeting_date', $session->meeting_date->format('Y-m-d')) }}" class="input mt-1.5" required></label>
                <label class="label sm:col-span-2">Topik<input type="text" name="topic" maxlength="255" value="{{ old('topic', $session->topic) }}" class="input mt-1.5"></label>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <button type="button" id="all-present" class="btn btn-soft btn-sm">Semua hadir</button>
                <span class="hint !mt-0">H hadir &middot; S sakit &middot; I izin &middot; A alpa @if ($self) &middot; yang belum presensi baru dicatat Alpa saat sesi ditutup @endif</span>
            </div>

            <div class="table-wrap mt-3">
                <table class="table">
                    <thead><tr><th class="w-10">No</th><th>Nama siswa</th><th>Kehadiran</th><th>Catatan</th></tr></thead>
                    <tbody>
                        @forelse ($members as $i => $member)
                            @php
                                $rec = $records->get($member->id);
                                $current = old('status.'.$member->id, $rec?->status ?? ($self ? 'A' : 'H'));
                            @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="font-semibold">
                                    {{ $member->name }}
                                    @unless ($member->is_active)<span class="badge badge-muted ml-1">Nonaktif</span>@endunless
                                    @if ($rec?->source === 'siswa')<span class="badge badge-success ml-1">Presensi {{ $rec->checked_at?->format('H:i') }}@if ($rec->distance_m !== null) &middot; {{ $rec->distance_m }} m @endif</span>
                                    @elseif ($self && ! $rec)<span class="badge badge-muted ml-1">Belum presensi</span>@endif
                                </td>
                                @if ($member->is_active)
                                    <td>
                                        <input type="hidden" name="seen[{{ $member->id }}]" value="{{ $rec?->status }}">
                                        <div class="flex flex-wrap gap-3">
                                            @foreach ($statuses as $code => $name)
                                                <label class="inline-flex items-center gap-1.5 text-sm">
                                                    <input type="radio" name="status[{{ $member->id }}]" value="{{ $code }}" class="h-4 w-4 accent-brand" @checked($current === $code)>
                                                    {{ $code }}
                                                </label>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td><input type="text" name="note[{{ $member->id }}]" maxlength="255" value="{{ old('note.'.$member->id, $records->get($member->id)?->note) }}" class="input !py-1.5" aria-label="Catatan {{ $member->name }}"></td>
                                @else
                                    <td colspan="2" class="text-muted">Tidak ikut presensi (akun nonaktif).</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary mt-4">Simpan Presensi</button>
        </form>

        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('teacher.attendance.close', $session) }}" data-confirm="Tutup presensi pertemuan ini? Setelah ditutup, hanya admin yang bisa mengoreksi.">
                @csrf
                <button type="submit" class="btn btn-soft">Tutup Presensi</button>
            </form>
            <form method="POST" action="{{ route('teacher.attendance.destroy', $session) }}" data-confirm="Hapus sesi presensi ini beserta isinya?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Hapus Sesi</button>
            </form>
        </div>

        <script>
            document.getElementById('all-present').addEventListener('click', function () {
                document.querySelectorAll('input[type=radio][value=H]').forEach(function (r) { r.checked = true; });
            });
        </script>
    @else
        <div class="card">
            <p class="mb-3 text-sm text-muted">{{ $session->meeting_date->format('d M Y') }}@if ($session->topic) &middot; {{ $session->topic }}@endif</p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th class="w-10">No</th><th>Nama siswa</th><th>Kehadiran</th><th>Catatan</th></tr></thead>
                    <tbody>
                        @forelse ($members as $i => $member)
                            @php $record = $records->get($member->id); @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td class="font-semibold">{{ $member->name }}</td>
                                <td>
                                    @if ($record)
                                        <span class="badge {{ $badges[$record->status] ?? 'badge-muted' }}">{{ $statuses[$record->status] ?? $record->status }}</span>
                                        @if ($record->corrections_count > 0)
                                            <span class="badge badge-warning ml-1">Dikoreksi admin</span>
                                        @endif
                                    @else
                                        <span class="text-muted">Belum tercatat</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $record?->note }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Belum ada siswa di kelas ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
    @endif
@endsection
