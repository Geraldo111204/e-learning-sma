<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Learning Materials | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #f4f6fb; --card: #ffffff; --ink: #1f2540; --muted: #6b7394;
            --line: #e6e9f4; --brand: #5b4fe0; --brand-soft: #eeecff; --accent: #ffb703;
            --video: #ef476f; --file: #118ab2; --ok: #06b887;
            --radius: 18px; --shadow: 0 8px 24px rgba(40, 50, 110, .08);
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Nunito', system-ui, sans-serif; background: var(--bg); color: var(--ink); line-height: 1.5; }
        button { font-family: inherit; cursor: pointer; border: 0; }

        /* Top bar */
        .topbar { position: sticky; top: 0; z-index: 20; background: rgba(255,255,255,.92); backdrop-filter: blur(8px); border-bottom: 1px solid var(--line); }
        .topbar-in { max-width: 1100px; margin: auto; padding: 12px 20px; display: flex; align-items: center; gap: 16px; }
        .logo { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 20px; color: var(--brand); }
        .logo-mark { width: 38px; height: 38px; border-radius: 12px; background: linear-gradient(135deg, var(--brand), #8b7bff); display: grid; place-items: center; color: #fff; font-size: 20px; }
        .logo small { display: block; font-size: 11px; font-weight: 600; color: var(--muted); margin-top: -4px; }
        .spacer { flex: 1; }
        .btn-teacher { background: var(--accent); color: #5a3d00; font-weight: 800; font-size: 14px; padding: 9px 16px; border-radius: 12px; text-decoration: none; white-space: nowrap; transition: .15s; }
        .btn-teacher:hover { transform: translateY(-1px); }
        .user { display: flex; align-items: center; gap: 10px; font-weight: 700; font-size: 14px; }
        .avatar { width: 38px; height: 38px; border-radius: 50%; background: var(--accent); color: #5a3d00; display: grid; place-items: center; font-weight: 800; }
        .user small { display: block; color: var(--muted); font-weight: 600; font-size: 12px; }

        .wrap { max-width: 1100px; margin: auto; padding: 24px 20px 60px; }

        /* Hero */
        .hero { background: linear-gradient(120deg, #4b3fd1, #7a6cff 60%, #9d8fff); color: #fff; border-radius: 24px; padding: 28px; display: flex; flex-wrap: wrap; gap: 20px; align-items: center; justify-content: space-between; position: relative; overflow: hidden; box-shadow: var(--shadow); }
        .hero::after { content: ""; position: absolute; right: -40px; top: -60px; width: 220px; height: 220px; border-radius: 50%; background: rgba(255,255,255,.12); }
        .hero h1 { font-size: 28px; font-weight: 800; }
        .hero p { opacity: .9; margin-top: 4px; }
        .chips { display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
        .chip { background: rgba(255,255,255,.2); padding: 4px 12px; border-radius: 99px; font-size: 13px; font-weight: 700; }
        .stats { display: flex; gap: 12px; z-index: 1; }
        .stat { background: rgba(255,255,255,.16); border-radius: 16px; padding: 12px 18px; text-align: center; min-width: 96px; }
        .stat b { font-size: 24px; display: block; }
        .stat span { font-size: 12px; opacity: .9; }

        /* Tabs */
        .tabs-label { margin: 28px 0 10px; font-weight: 800; font-size: 14px; color: var(--muted); text-transform: uppercase; letter-spacing: .06em; }
        .tabs { display: flex; gap: 10px; overflow-x: auto; padding-bottom: 8px; scrollbar-width: thin; }
        .tab { flex: 0 0 auto; display: flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: 99px; background: var(--card); color: var(--ink); font-weight: 700; font-size: 15px; border: 2px solid transparent; box-shadow: 0 2px 8px rgba(40,50,110,.06); transition: .2s; }
        .tab:hover { transform: translateY(-2px); }
        .tab.active { background: var(--brand); color: #fff; box-shadow: 0 6px 16px rgba(91,79,224,.35); }

        /* Panel */
        .panel { display: none; margin-top: 18px; animation: fade .3s ease; }
        .panel.active { display: block; }
        @keyframes fade { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        .subject-head { background: linear-gradient(120deg, var(--c1), var(--c2)); color: #fff; border-radius: var(--radius); padding: 22px 24px; display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; box-shadow: var(--shadow); }
        .sh-left { display: flex; gap: 16px; align-items: center; }
        .sh-emoji { width: 62px; height: 62px; border-radius: 18px; background: rgba(255,255,255,.25); display: grid; place-items: center; font-size: 32px; }
        .subject-head h2 { font-size: 24px; font-weight: 800; }
        .sh-meta { font-size: 14px; opacity: .95; display: flex; gap: 14px; flex-wrap: wrap; margin-top: 2px; }
        .progress-box { min-width: 200px; }
        .progress-box small { font-weight: 700; font-size: 13px; }
        .bar { height: 10px; background: rgba(255,255,255,.3); border-radius: 99px; margin-top: 6px; overflow: hidden; }
        .bar i { display: block; height: 100%; width: 0; background: #fff; border-radius: 99px; transition: width .4s; }

        /* Toolbar */
        .toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 18px 0; }
        .search { flex: 1; min-width: 220px; position: relative; }
        .search input { width: 100%; padding: 12px 16px 12px 42px; border-radius: 14px; border: 2px solid var(--line); font-family: inherit; font-size: 15px; background: #fff; outline: none; }
        .search input:focus { border-color: var(--brand); }
        .search::before { content: "🔍"; position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-size: 15px; }
        .filter { display: flex; background: #fff; border-radius: 14px; padding: 4px; border: 2px solid var(--line); }
        .filter button { background: transparent; padding: 8px 16px; border-radius: 10px; font-weight: 700; font-size: 14px; color: var(--muted); }
        .filter button.on { background: var(--brand-soft); color: var(--brand); }

        /* Meetings */
        .meeting { background: var(--card); border-radius: var(--radius); box-shadow: var(--shadow); margin-bottom: 14px; overflow: hidden; border: 1px solid var(--line); }
        .meeting summary { list-style: none; cursor: pointer; padding: 16px 20px; display: flex; align-items: center; gap: 14px; font-weight: 800; }
        .meeting summary::-webkit-details-marker { display: none; }
        .m-num { background: var(--brand-soft); color: var(--brand); border-radius: 12px; padding: 6px 12px; font-size: 13px; white-space: nowrap; }
        .m-count { margin-left: auto; font-size: 13px; color: var(--muted); font-weight: 700; }
        .m-arrow { transition: .2s; color: var(--muted); }
        .meeting[open] .m-arrow { transform: rotate(180deg); }
        .items { border-top: 1px solid var(--line); }

        .item { display: flex; align-items: center; gap: 14px; padding: 14px 20px; border-bottom: 1px solid var(--line); transition: .15s; }
        .item:last-child { border-bottom: 0; }
        .item:hover { background: #fafbff; }
        .item.hide { display: none; }
        .item.done .i-title { text-decoration: line-through; color: var(--muted); }
        .i-icon { flex: 0 0 auto; width: 48px; height: 48px; border-radius: 14px; display: grid; place-items: center; font-weight: 800; font-size: 11px; color: #fff; }
        .i-icon.file { background: var(--file); }
        .i-icon.video { background: var(--video); font-size: 20px; }
        .i-body { flex: 1; min-width: 0; }
        .i-title { font-weight: 800; font-size: 15.5px; }
        .i-desc { font-size: 13.5px; color: var(--muted); }
        .i-meta { font-size: 12px; color: var(--muted); margin-top: 2px; font-weight: 600; }
        .badge { display: inline-block; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 99px; margin-right: 6px; }
        .badge.file { background: #e0f4fb; color: var(--file); }
        .badge.video { background: #ffe3ea; color: var(--video); }
        .btn { padding: 9px 16px; border-radius: 12px; font-weight: 800; font-size: 14px; white-space: nowrap; transition: .15s; }
        .btn:hover { transform: translateY(-1px); }
        a.btn { text-decoration: none; display: inline-block; }
        .btn-file { background: var(--brand-soft); color: var(--brand); }
        .btn-video { background: var(--video); color: #fff; }
        .done-box { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: var(--muted); cursor: pointer; user-select: none; }
        .done-box input { width: 18px; height: 18px; accent-color: var(--ok); cursor: pointer; }

        .empty { text-align: center; padding: 50px 20px; background: #fff; border-radius: var(--radius); color: var(--muted); font-weight: 700; box-shadow: var(--shadow); }
        .no-result { display: none; text-align: center; padding: 30px; color: var(--muted); font-weight: 700; }

        /* Modal */
        .modal { position: fixed; inset: 0; background: rgba(15,18,40,.7); display: none; align-items: center; justify-content: center; z-index: 50; padding: 16px; }
        .modal.open { display: flex; }
        .modal-box { width: 100%; max-width: 860px; background: #fff; border-radius: 20px; overflow: hidden; animation: fade .25s; }
        .modal-top { display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; gap: 12px; }
        .modal-top h3 { font-size: 17px; font-weight: 800; }
        .x { background: var(--bg); width: 36px; height: 36px; border-radius: 50%; font-size: 18px; }
        .video-frame { position: relative; padding-top: 56.25%; background: #000; }
        .video-frame iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
        .modal-bottom { padding: 12px 18px; font-size: 14px; color: var(--muted); display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
        .modal-bottom a { color: var(--video); font-weight: 800; text-decoration: none; }

        .toast { position: fixed; left: 50%; bottom: 28px; transform: translateX(-50%) translateY(30px); background: var(--ink); color: #fff; padding: 12px 20px; border-radius: 14px; font-weight: 700; font-size: 14px; opacity: 0; pointer-events: none; transition: .3s; z-index: 60; max-width: 90vw; text-align: center; }
        .toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }

        @media (max-width: 720px) {
            .hero h1 { font-size: 22px; }
            .user div { display: none; }
            .item { flex-wrap: wrap; }
            .i-body { flex-basis: calc(100% - 70px); }
            .progress-box { width: 100%; }
            .btn-teacher { font-size: 13px; padding: 8px 12px; }
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="topbar-in">
        <div class="logo">
            <div class="logo-mark">🎓</div>
            <div>LearnHub<small>E-Learning SMA</small></div>
        </div>
        <div class="spacer"></div>
        <a href="{{ route('teacher.materials.index') }}" class="btn-teacher">👩‍🏫 Teacher Mode</a>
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