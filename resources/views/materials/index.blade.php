@extends('layouts.app')

@section('title', 'Materi')
@section('subtitle', 'Kelas '.$student['class'].' · Tahun ajaran '.$student['year'])

@section('content')
    @if ($courses->isEmpty())
        <div class="card"><p class="empty">Belum ada mata pelajaran di kelasmu semester ini.</p></div>
    @else
        <div class="mb-4 flex gap-1 overflow-x-auto">
            @foreach ($courses as $i => $course)
                <button type="button" class="tab cursor-pointer {{ $i === 0 ? 'tab-active' : '' }}" data-course="{{ $course['id'] }}">
                    {{ $course['subject'] }} <span class="ml-1 text-muted">{{ $course['materials']->count() }}</span>
                </button>
            @endforeach
        </div>

        <input type="search" id="search" class="input mb-4 max-w-sm" placeholder="Cari materi">

        @foreach ($courses as $i => $course)
            <section class="panel space-y-4" data-course="{{ $course['id'] }}" @if ($i > 0) hidden @endif>
                <p class="text-sm text-muted">Guru: <b class="text-ink">{{ $course['teacher'] }}</b></p>
                @forelse ($course['meetings'] as $number => $items)
                    <div class="card">
                        <h3 class="card-title mb-3">Pertemuan {{ $number }}</h3>
                        @foreach ($items as $material)
                            <div class="item border-b border-line py-3 last:border-0" data-text="{{ strtolower($material->title.' '.$material->description) }}">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div class="font-semibold">
                                            <span class="badge {{ $material->is_video ? 'badge-danger' : 'badge-primary' }} mr-1">{{ $material->is_video ? 'VIDEO' : $material->file_extension }}</span>
                                            {{ $material->title }}
                                        </div>
                                        @if ($material->description)
                                            <div class="text-[13px] text-muted">{{ $material->description }}</div>
                                        @endif
                                    </div>
                                    @if ($material->is_video)
                                        <a href="{{ $material->video_url }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Buka di YouTube</a>
                                    @else
                                        <a href="{{ route('materials.download', $material) }}" class="btn btn-soft btn-sm">Unduh</a>
                                    @endif
                                </div>
                                @if ($material->is_video && $material->youtube_id)
                                    <details class="mt-2 text-sm">
                                        <summary class="cursor-pointer font-semibold text-brand">Tonton di sini</summary>
                                        <iframe class="mt-2 aspect-video w-full max-w-2xl rounded-xl" loading="lazy" allowfullscreen
                                                src="https://www.youtube-nocookie.com/embed/{{ $material->youtube_id }}" title="{{ $material->title }}"></iframe>
                                    </details>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="empty">Belum ada materi untuk mapel ini.</p>
                @endforelse
            </section>
        @endforeach

        <script>
            document.querySelectorAll('button[data-course]').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    document.querySelectorAll('button[data-course]').forEach(function (t) { t.classList.toggle('tab-active', t === tab); });
                    document.querySelectorAll('.panel').forEach(function (p) { p.hidden = p.dataset.course !== tab.dataset.course; });
                });
            });
            document.getElementById('search').addEventListener('input', function () {
                var q = this.value.toLowerCase();
                document.querySelectorAll('.item').forEach(function (item) { item.hidden = item.dataset.text.indexOf(q) === -1; });
            });
        </script>
    @endif
@endsection
