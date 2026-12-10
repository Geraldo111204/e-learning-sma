@extends('layouts.app')

@section('title', 'Presensi')
@section('subtitle', now()->locale('id')->translatedFormat('l, d F Y'))

@section('content')
    @if ($labels === [])
        <div class="card">
            <p class="empty">Tidak ada mata pelajaran. Kamu belum terdaftar di kelas atau belum ada mapel di semester ini. Hubungi admin.</p>
        </div>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($labels as $taId => $label)
                @php
                    $session = $sessions->get($taId);
                    $record = $session ? $records->get($session->id) : null;
                    $offline = $session && $session->mode === 'offline';
                @endphp
                <div class="card self-start">
                    <div class="card-head">
                        <h3 class="card-title">{{ $label }}</h3>
                        @if ($session)
                            <span class="badge {{ $offline ? 'badge-warning' : 'badge-primary' }}">{{ $offline ? 'Tatap muka' : 'Jarak jauh' }}</span>
                        @endif
                    </div>

                    @if ($record)
                        <div class="notice notice-success !mb-0">
                            Kehadiranmu tercatat: <b>{{ $statuses[$record->status] ?? $record->status }}</b>
                            @if ($record->checked_at) pukul {{ $record->checked_at->format('H:i') }} @endif
                            @if ($record->source === 'guru') (dicatat guru) @endif
                        </div>
                    @elseif (! $session || ! $session->opened_at)
                        <p class="empty">Presensi belum dibuka.</p>
                    @elseif ($session->is_closed)
                        <p class="empty">Presensi sudah ditutup guru.</p>
                    @else
                        <form method="POST" action="{{ route('student.presence.store', $session) }}" @if ($offline) data-offline @endif class="space-y-3">
                            @csrf
                            <p class="text-sm text-muted">
                                Pertemuan {{ $session->meeting_number }}@if ($session->topic) &middot; {{ $session->topic }}@endif
                            </p>

                            @if ($offline)
                                <p class="text-sm">Presensi ini hanya bisa dilakukan dalam radius <b>{{ $radius }} m</b> dari sekolah.</p>

                                @if ($simulate)
                                    <label class="label">Lokasi (mode demo)
                                        <select name="sim" class="input mt-1.5">
                                            <option value="sekolah">Saya di sekolah</option>
                                            <option value="luar">Saya di luar sekolah</option>
                                            <option value="gps">Pakai GPS perangkat</option>
                                        </select>
                                    </label>
                                @endif
                                <input type="hidden" name="lat">
                                <input type="hidden" name="lng">
                            @endif

                            <button type="submit" class="btn btn-primary w-full">Presensi</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>

        <script>
            document.querySelectorAll('form[data-offline]').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    var sim = form.querySelector('[name=sim]');
                    if (sim && sim.value !== 'gps') return;          // mode demo: lokasi ditentukan server
                    if (form.dataset.located === '1') return;        // koordinat sudah terisi
                    e.preventDefault();

                    if (! navigator.geolocation) { alert('Browser ini tidak mendukung lokasi.'); return; }

                    navigator.geolocation.getCurrentPosition(function (pos) {
                        form.querySelector('[name=lat]').value = pos.coords.latitude;
                        form.querySelector('[name=lng]').value = pos.coords.longitude;
                        form.dataset.located = '1';
                        form.submit();
                    }, function () {
                        alert('Lokasimu belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.');
                    }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 });
                });
            });
        </script>
    @endif
@endsection
