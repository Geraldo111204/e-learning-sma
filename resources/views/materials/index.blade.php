<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Learning Materials | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/student-materials.css') }}">
</head>
<body>

<header class="topbar">
    <div class="topbar-in">
        <div class="logo">
            <div class="logo-mark">🎓</div>
            <div>LearnHub<small>E-Learning SMA</small></div>
        </div>
        <div class="spacer"></div>
        <nav style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;align-items:center">
            @foreach (config('menu.' . auth()->user()->role, []) as $navItem)
                @if (Route::has($navItem['route']))
                    <a href="{{ route($navItem['route']) }}" style="padding:8px 14px;border-radius:12px;font-weight:800;font-size:14px;text-decoration:none;white-space:nowrap;{{ request()->routeIs($navItem['match'] ?? $navItem['route']) ? 'background:#5b4fe0;color:#fff' : 'background:#eeecff;color:#5b4fe0' }}">{{ $navItem['label'] }}</a>
                @endif
            @endforeach
            <form method="POST" action="{{ route('logout') }}" style="margin:0">
                @csrf
                <button type="submit" style="padding:8px 14px;border-radius:12px;font-weight:800;font-size:14px;background:#ffe3e4;color:#e5383b;cursor:pointer;border:0">Keluar</button>
            </form>
        </nav>
        <div class="user">
            <div class="avatar">{{ strtoupper(substr($student['name'], 0, 1)) }}</div>
            <div>{{ $student['name'] }}<small>Class {{ $student['class'] }}</small></div>
        </div>
    </div>
</header>

<main class="wrap">

    <section class="hero">
        <div style="z-index:1">
            <h1>Hi, {{ explode(' ', $student['name'])[0] }}! 👋</h1>
            <p>Ready to learn something new today?</p>
            <div class="chips">
                <span class="chip">🏫 Class {{ $student['class'] }}</span>
                <span class="chip">📅 Academic Year {{ $student['year'] }}</span>
            </div>
        </div>
        <div class="stats">
            <div class="stat"><b>{{ $courses->count() }}</b><span>Subjects</span></div>
            <div class="stat"><b>{{ $courses->sum(fn($c) => $c['materials']->count()) }}</b><span>Materials</span></div>
            <div class="stat"><b id="statDone">0</b><span>Completed</span></div>
        </div>
    </section>

    <div class="tabs-label">My Subjects</div>
    <nav class="tabs" id="tabs">
        @foreach ($courses as $i => $course)
            <button class="tab {{ $i === 0 ? 'active' : '' }}" data-target="{{ $course['id'] }}">
                <span>{{ $course['emoji'] }}</span> {{ $course['subject'] }}
            </button>
        @endforeach
    </nav>

    @foreach ($courses as $i => $course)
        <section class="panel {{ $i === 0 ? 'active' : '' }}" id="panel-{{ $course['id'] }}" data-course="{{ $course['id'] }}">

            <div class="subject-head" style="--c1: {{ $course['color'][0] }}; --c2: {{ $course['color'][1] }}">
                <div class="sh-left">
                    <div class="sh-emoji">{{ $course['emoji'] }}</div>
                    <div>
                        <h2>{{ $course['subject'] }}</h2>
                        <div class="sh-meta">
                            <span>👩‍🏫 {{ $course['teacher'] }}</span>
                            <span>🏫 Class {{ $course['class'] }}</span>
                            <span>🔖 {{ $course['code'] }}</span>
                        </div>
                    </div>
                </div>
                <div class="progress-box">
                    <small><span class="p-done">0</span> / {{ $course['materials']->count() }} materials completed</small>
                    <div class="bar"><i class="p-bar"></i></div>
                </div>
            </div>

            @if ($course['materials']->isEmpty())
                <div class="empty" style="margin-top:18px">📭 No materials yet for this subject.</div>
            @else
                <div class="toolbar">
                    <div class="search"><input type="text" class="js-search" placeholder="Search materials in {{ $course['subject'] }}..."></div>
                    <div class="filter">
                        <button class="on" data-filter="all">All</button>
                        <button data-filter="file">📄 Files</button>
                        <button data-filter="video">🎬 Videos</button>
                    </div>
                </div>

                @foreach ($course['meetings'] as $meetingNo => $items)
                    <details class="meeting" open>
                        <summary>
                            <span class="m-num">Meeting {{ $meetingNo }}</span>
                            <span>{{ $items->first()->title }}</span>
                            <span class="m-count">{{ $items->count() }} items</span>
                            <span class="m-arrow">▾</span>
                        </summary>
                        <div class="items">
                            @foreach ($items as $m)
                                <article class="item"
                                         data-id="{{ $m->id }}"
                                         data-type="{{ $m->material_type }}"
                                         data-search="{{ strtolower($m->title . ' ' . $m->description) }}">
                                    @if ($m->is_video)
                                        <div class="i-icon video">▶</div>
                                    @else
                                        <div class="i-icon file">{{ $m->file_extension }}</div>
                                    @endif

                                    <div class="i-body">
                                        <div class="i-title">{{ $m->title }}</div>
                                        <div class="i-desc">{{ $m->description }}</div>
                                        <div class="i-meta">
                                            @if ($m->is_video)
                                                <span class="badge video">VIDEO</span> YouTube
                                            @else
                                                <span class="badge file">FILE</span> {{ $m->file_name }} · {{ $m->file_size_label }}
                                            @endif
                                        </div>
                                    </div>

                                    <label class="done-box">
                                        <input type="checkbox" class="js-done" data-id="{{ $m->id }}"> Done
                                    </label>

                                    @if ($m->is_video)
                                        <button class="btn btn-video js-video"
                                                data-yt="{{ $m->youtube_id }}"
                                                data-url="{{ $m->video_url }}"
                                                data-title="{{ $m->title }}">▶ Watch</button>
                                    @else
                                        <a class="btn btn-file" href="{{ route('materials.download', $m) }}">⬇ Download</a>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </details>
                @endforeach

                <div class="no-result">😕 No materials match your search.</div>
            @endif
        </section>
    @endforeach
</main>

<!-- Video modal -->
<div class="modal" id="videoModal">
    <div class="modal-box">
        <div class="modal-top">
            <h3 id="vmTitle">Video</h3>
            <button class="x" id="vmClose" aria-label="Close">✕</button>
        </div>
        <div class="video-frame"><iframe id="vmFrame" src="" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe></div>
        <div class="modal-bottom">
            <span>Video not playing?</span>
            <a id="vmLink" href="#" target="_blank" rel="noopener">Open on YouTube ↗</a>
        </div>
    </div>
</div>

<div class="toast" id="toast"></div>

<script>
(function () {
    var STORE = 'learnhub_done_materials';
    var done = {};
    try { done = JSON.parse(localStorage.getItem(STORE) || '{}'); } catch (e) { done = {}; }

    function save() { try { localStorage.setItem(STORE, JSON.stringify(done)); } catch (e) {} }

    function toast(msg) {
        var t = document.getElementById('toast');
        t.textContent = msg; t.classList.add('show');
        clearTimeout(t._h); t._h = setTimeout(function () { t.classList.remove('show'); }, 3500);
    }

    /* ---------- Progress ---------- */
    function refreshProgress() {
        var totalDone = 0;
        document.querySelectorAll('.panel').forEach(function (panel) {
            var items = panel.querySelectorAll('.item');
            var d = 0;
            items.forEach(function (it) {
                var id = it.getAttribute('data-id');
                var isDone = !!done[id];
                it.classList.toggle('done', isDone);
                it.querySelector('.js-done').checked = isDone;
                if (isDone) d++;
            });
            totalDone += d;
            var doneEl = panel.querySelector('.p-done');
            var barEl = panel.querySelector('.p-bar');
            if (doneEl) doneEl.textContent = d;
            if (barEl) barEl.style.width = (items.length ? (d / items.length) * 100 : 0) + '%';
        });
        document.getElementById('statDone').textContent = totalDone;
    }

    document.querySelectorAll('.js-done').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var id = cb.getAttribute('data-id');
            if (cb.checked) { done[id] = 1; } else { delete done[id]; }
            save(); refreshProgress();
        });
    });

    /* ---------- Tabs ---------- */
    function openTab(id) {
        document.querySelectorAll('.tab').forEach(function (t) {
            t.classList.toggle('active', t.getAttribute('data-target') === String(id));
        });
        document.querySelectorAll('.panel').forEach(function (p) {
            p.classList.toggle('active', p.getAttribute('data-course') === String(id));
        });
        history.replaceState(null, '', '#subject-' + id);
    }
    document.querySelectorAll('.tab').forEach(function (t) {
        t.addEventListener('click', function () { openTab(t.getAttribute('data-target')); });
    });
    var m = location.hash.match(/subject-(\d+)/);
    if (m && document.getElementById('panel-' + m[1])) { openTab(m[1]); }

    /* ---------- Search & filter ---------- */
    function applyFilter(panel) {
        var q = (panel.querySelector('.js-search').value || '').toLowerCase().trim();
        var onBtn = panel.querySelector('.filter button.on');
        var type = onBtn ? onBtn.getAttribute('data-filter') : 'all';
        var visible = 0;
        panel.querySelectorAll('.item').forEach(function (it) {
            var okType = (type === 'all') || it.getAttribute('data-type') === type;
            var okText = !q || it.getAttribute('data-search').indexOf(q) !== -1;
            var show = okType && okText;
            it.classList.toggle('hide', !show);
            if (show) visible++;
        });
        panel.querySelectorAll('.meeting').forEach(function (mt) {
            mt.style.display = mt.querySelectorAll('.item:not(.hide)').length ? '' : 'none';
        });
        panel.querySelector('.no-result').style.display = visible ? 'none' : 'block';
    }
    document.querySelectorAll('.panel').forEach(function (panel) {
        var s = panel.querySelector('.js-search');
        if (!s) return;
        s.addEventListener('input', function () { applyFilter(panel); });
        panel.querySelectorAll('.filter button').forEach(function (b) {
            b.addEventListener('click', function () {
                panel.querySelectorAll('.filter button').forEach(function (x) { x.classList.remove('on'); });
                b.classList.add('on'); applyFilter(panel);
            });
        });
    });

    /* ---------- Video modal ---------- */
    var modal = document.getElementById('videoModal');
    var frame = document.getElementById('vmFrame');
    function closeVideo() { modal.classList.remove('open'); frame.src = ''; }
    document.querySelectorAll('.js-video').forEach(function (b) {
        b.addEventListener('click', function () {
            var yt = b.getAttribute('data-yt');
            if (!yt) { toast('Invalid video link.'); return; }
            document.getElementById('vmTitle').textContent = b.getAttribute('data-title');
            document.getElementById('vmLink').href = b.getAttribute('data-url');
            frame.src = 'https://www.youtube.com/embed/' + yt + '?rel=0&autoplay=1';
            modal.classList.add('open');
        });
    });
    document.getElementById('vmClose').addEventListener('click', closeVideo);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeVideo(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeVideo(); });

    refreshProgress();

    @if (session('error'))
        toast(@json(session('error')));
    @endif
})();
</script>
</body>
</html>