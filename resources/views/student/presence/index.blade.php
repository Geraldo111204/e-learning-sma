@extends('layouts.app')

@section('title', 'Presensi')
@section('subtitle', now()->locale('id')->translatedFormat('l, d F Y'))

@push('styles')
<style>
    .hadir-wrap { display: grid; place-items: center; padding: 3rem 0; overflow: hidden; }
    .hadir-bubble { position: relative; width: 190px; height: 190px; display: grid; place-items: center; animation: bubble-in .7s cubic-bezier(.2,1.4,.4,1) both, bubble-float 4s ease-in-out .8s infinite; }
    .hadir-core { position: relative; z-index: 2; width: 100%; height: 100%; border-radius: 50%; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 1rem; color: #fff;
        background: radial-gradient(circle at 30% 25%, #6ee7b7, #10b981 55%, #047857); box-shadow: 0 14px 40px rgba(16,185,129,.45), inset 0 -8px 18px rgba(0,0,0,.12), inset 0 8px 14px rgba(255,255,255,.3); }
    .hadir-core svg { width: 34px; height: 34px; }
    .hadir-core b { font-size: 1.55rem; line-height: 1.1; letter-spacing: .02em; }
    .hadir-name { font-size: .8rem; font-weight: 600; max-width: 140px; line-height: 1.15; margin-top: .15rem; }
    .hadir-core small { font-size: .68rem; opacity: .85; margin-top: .2rem; }
    .hadir-ring { position: absolute; inset: 0; border-radius: 50%; border: 2px solid #10b981; opacity: 0; animation: ring-out 2.4s ease-out infinite; }
    .hadir-ring.r2 { animation-delay: 1.2s; }
    @keyframes bubble-in { 0% { transform: scale(.2); opacity: 0; } 100% { transform: scale(1); opacity: 1; } }
    @keyframes bubble-float { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-7px); } }
    @keyframes ring-out { 0% { transform: scale(1); opacity: .55; } 100% { transform: scale(1.7); opacity: 0; } }
    @media (prefers-reduced-motion: reduce) { .hadir-bubble, .hadir-ring { animation: none; } }
</style>
@endpush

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

                    @if ($record && $record->status === 'H' && $record->source === 'siswa')
                        <div class="hadir-wrap">
                            <div class="hadir-bubble">
                                <span class="hadir-ring"></span><span class="hadir-ring r2"></span>
                                <div class="hadir-core">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                    <b>Hadir</b>
                                    <span class="hadir-name">{{ auth()->user()->name }}</span>
                                    <small>{{ $record->checked_at?->format('H:i') }}@if ($record->distance_m !== null) &middot; {{ $record->distance_m }} m dari sekolah @endif</small>
                                </div>
                            </div>
                        </div>
                    @elseif ($record)
                        <div class="notice notice-success !mb-0">
                            Kehadiranmu tercatat: <b>{{ $statuses[$record->status] ?? $record->status }}</b>
                            @if ($record->checked_at) pukul {{ $record->checked_at->format('H:i') }} @endif
                            @if ($record->source === 'guru') (dicatat guru) @endif
                        </div>
                    @elseif ($session && $session->mode === 'manual' && ! $session->is_closed)
                        <p class="empty">Presensi pertemuan ini diisi langsung oleh guru.</p>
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
