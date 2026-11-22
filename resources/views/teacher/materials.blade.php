<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Teacher Mode | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #f4f6fb; --card: #fff; --ink: #1f2540; --muted: #6b7394; --line: #e6e9f4;
            --brand: #5b4fe0; --brand-soft: #eeecff; --accent: #ffb703;
            --video: #ef476f; --file: #118ab2; --ok: #06b887; --danger: #e5383b;
            --radius: 18px; --shadow: 0 8px 24px rgba(40,50,110,.08);
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Nunito', system-ui, sans-serif; background: var(--bg); color: var(--ink); line-height: 1.5; }
        button, input, select, textarea { font-family: inherit; }
        button { cursor: pointer; border: 0; }
        a { text-decoration: none; }

        .topbar { position: sticky; top: 0; z-index: 20; background: rgba(255,255,255,.92); backdrop-filter: blur(8px); border-bottom: 1px solid var(--line); }
        .topbar-in { max-width: 1180px; margin: auto; padding: 12px 20px; display: flex; align-items: center; gap: 14px; }
        .logo { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 20px; color: var(--brand); }
        .logo-mark { width: 38px; height: 38px; border-radius: 12px; background: linear-gradient(135deg, var(--brand), #8b7bff); display: grid; place-items: center; font-size: 20px; }
        .mode { background: var(--accent); color: #5a3d00; font-weight: 800; font-size: 12px; padding: 4px 12px; border-radius: 99px; }
        .spacer { flex: 1; }
        .btn-back { background: var(--brand-soft); color: var(--brand); font-weight: 800; padding: 9px 16px; border-radius: 12px; font-size: 14px; }

        .wrap { max-width: 1180px; margin: auto; padding: 24px 20px 60px; }
        .page-title h1 { font-size: 26px; font-weight: 800; }
        .page-title p { color: var(--muted); }

        .tabs { display: flex; gap: 10px; overflow-x: auto; padding: 16px 0 8px; }
        .tab { flex: 0 0 auto; display: flex; align-items: center; gap: 8px; padding: 9px 16px; border-radius: 99px; background: var(--card); color: var(--ink); font-weight: 700; font-size: 14.5px; box-shadow: 0 2px 8px rgba(40,50,110,.06); transition: .2s; }
        .tab small { background: var(--brand-soft); color: var(--brand); padding: 0 8px; border-radius: 99px; font-weight: 800; }
        .tab.active { background: var(--brand); color: #fff; box-shadow: 0 6px 16px rgba(91,79,224,.35); }
        .tab.active small { background: rgba(255,255,255,.25); color: #fff; }

        .alert { padding: 14px 18px; border-radius: 14px; font-weight: 700; margin: 14px 0; }
        .alert.ok { background: #dcf8ee; color: #05694c; }
        .alert.err { background: #ffe3e4; color: #a4161a; }
        .alert ul { margin: 6px 0 0 18px; font-weight: 600; }

        .grid { display: grid; grid-template-columns: 380px 1fr; gap: 22px; margin-top: 12px; align-items: start; }
        @media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }

        .card { background: var(--card); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--line); padding: 22px; }
        .form-card { position: sticky; top: 84px; }
        .card h2 { font-size: 18px; font-weight: 800; margin-bottom: 4px; }
        .card .sub { color: var(--muted); font-size: 13.5px; margin-bottom: 14px; }

        .seg { display: grid; grid-template-columns: 1fr 1fr; background: var(--bg); padding: 4px; border-radius: 14px; margin-bottom: 14px; }
        .seg button { background: transparent; padding: 10px; border-radius: 10px; font-weight: 800; font-size: 14px; color: var(--muted); }
        .seg button.on { background: #fff; color: var(--brand); box-shadow: 0 2px 8px rgba(40,50,110,.1); }

        label.lb { display: block; font-weight: 800; font-size: 13.5px; margin: 12px 0 5px; }
        .input, textarea.input { width: 100%; padding: 11px 14px; border-radius: 12px; border: 2px solid var(--line); font-size: 15px; outline: none; background: #fff; }
        .input:focus { border-color: var(--brand); }
        textarea.input { resize: vertical; min-height: 78px; }

        .drop { display: block; border: 2px dashed #c5c9e6; border-radius: 14px; padding: 22px 14px; text-align: center; cursor: pointer; background: #fafbff; transition: .2s; }
        .drop:hover, .drop.over { border-color: var(--brand); background: var(--brand-soft); }
        .drop .big { font-size: 30px; }
        .drop b { display: block; font-size: 14.5px; }
        .drop small { color: var(--muted); }
        .drop input { display: none; }
        .picked { margin-top: 8px; font-weight: 700; font-size: 13.5px; color: var(--ok); word-break: break-all; }
        .picked.bad { color: var(--danger); }

        .preview { margin-top: 10px; display: none; border-radius: 14px; overflow: hidden; position: relative; background: #000; }
        .preview img { display: block; width: 100%; aspect-ratio: 16/9; object-fit: cover; opacity: .85; }
        .preview span { position: absolute; inset: 0; display: grid; place-items: center; font-size: 42px; color: #fff; }
        .hint { font-size: 12.5px; color: var(--muted); margin-top: 6px; }

        .submit { width: 100%; margin-top: 18px; background: linear-gradient(120deg, var(--brand), #7a6cff); color: #fff; padding: 13px; border-radius: 14px; font-weight: 800; font-size: 15.5px; box-shadow: 0 6px 16px rgba(91,79,224,.35); }
        .submit:hover { filter: brightness(1.05); }

        .list-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; gap: 10px; flex-wrap: wrap; }
        .list-head h2 { font-size: 20px; font-weight: 800; }
        .pill { background: var(--brand-soft); color: var(--brand); font-weight: 800; padding: 4px 12px; border-radius: 99px; font-size: 13px; }

        .meeting { background: var(--card); border-radius: var(--radius); border: 1px solid var(--line); box-shadow: var(--shadow); margin-bottom: 14px; overflow: hidden; }
        .meeting-h { padding: 12px 20px; background: #fafbff; border-bottom: 1px solid var(--line); font-weight: 800; display: flex; gap: 10px; align-items: center; }
        .m-num { background: var(--brand-soft); color: var(--brand); border-radius: 10px; padding: 3px 12px; font-size: 13px; }

        .item { display: flex; align-items: center; gap: 14px; padding: 14px 20px; border-bottom: 1px solid var(--line); }
        .item:last-child { border-bottom: 0; }
        .i-icon { flex: 0 0 auto; width: 46px; height: 46px; border-radius: 13px; display: grid; place-items: center; color: #fff; font-weight: 800; font-size: 11px; }
        .i-icon.file { background: var(--file); } .i-icon.video { background: var(--video); font-size: 18px; }
        .i-body { flex: 1; min-width: 0; }
        .i-title { font-weight: 800; }
        .i-desc { font-size: 13.5px; color: var(--muted); }
        .i-meta { font-size: 12px; color: var(--muted); font-weight: 600; margin-top: 2px; }
        .warn { background: #fff3cd; color: #7a5600; font-weight: 800; font-size: 11px; padding: 2px 8px; border-radius: 99px; margin-left: 6px; }
        .acts { display: flex; gap: 8px; }
        .b-edit { background: var(--brand-soft); color: var(--brand); padding: 8px 14px; border-radius: 10px; font-weight: 800; font-size: 13px; }
        .b-del { background: #ffe3e4; color: var(--danger); padding: 8px 14px; border-radius: 10px; font-weight: 800; font-size: 13px; }
        .empty { text-align: center; padding: 50px 20px; color: var(--muted); font-weight: 700; background: #fff; border-radius: var(--radius); box-shadow: var(--shadow); }

        .modal { position: fixed; inset: 0; background: rgba(15,18,40,.65); display: none; align-items: center; justify-content: center; padding: 16px; z-index: 50; }
        .modal.open { display: flex; }
        .modal-box { background: #fff; border-radius: 20px; width: 100%; max-width: 520px; padding: 24px; max-height: 92vh; overflow-y: auto; }
        .modal-box h3 { font-size: 19px; font-weight: 800; margin-bottom: 4px; }
        .row-btns { display: flex; gap: 10px; margin-top: 18px; }
        .row-btns .submit { margin-top: 0; }
        .cancel { flex: 0 0 auto; background: var(--bg); padding: 0 20px; border-radius: 14px; font-weight: 800; }

        @media (max-width: 640px) { .item { flex-wrap: wrap; } .acts { width: 100%; } }
    </style>
</head>
<body>

<header class="topbar">
    <div class="topbar-in">
        <div class="logo"><div class="logo-mark">🎓</div> LearnHub</div>
        <span class="mode">👩‍🏫 TEACHER MODE</span>
        <div class="spacer"></div>
        <a class="btn-back" href="{{ route('materials.index') }}">← Student View</a>
    </div>
</header>

<main class="wrap">
    <div class="page-title">
        <h1>Manage Learning Materials</h1>
        <p>Upload files and add YouTube videos for each subject and meeting.</p>
    </div>

    <nav class="tabs">
        @foreach ($courses as $c)
            <a class="tab {{ $c['id'] === $current['id'] ? 'active' : '' }}" href="{{ route('teacher.materials.index', ['subject' => $c['id']]) }}">
                <span>{{ $c['emoji'] }}</span> {{ $c['subject'] }} <small>{{ $counts[$c['id']] ?? 0 }}</small>
            </a>
        @endforeach
    </nav>

    @if (session('success'))
        <div class="alert ok">✅ {{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert err">⚠️ {{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert err">❌ Could not save. Please fix the following:
            <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid">
        {{-- ========== ADD FORM ========== --}}
        <div class="card form-card">
            <h2>➕ Add Material</h2>
            <p class="sub">{{ $current['emoji'] }} {{ $current['subject'] }} · Class {{ $current['class'] }}</p>

            <form method="POST" action="{{ route('teacher.materials.store') }}" enctype="multipart/form-data" id="addForm">
                @csrf
                <input type="hidden" name="teaching_assignment_id" value="{{ $current['id'] }}">
                <input type="hidden" name="material_type" id="typeInput" value="{{ old('material_type', 'file') }}">

                <div class="seg" id="seg">
                    <button type="button" data-type="file">📄 File</button>
                    <button type="button" data-type="video">🎬 YouTube Video</button>
                </div>

                <label class="lb">Meeting number</label>
                <input class="input" type="number" name="meeting_number" min="1" max="60" value="{{ old('meeting_number', $nextMeeting) }}" required>

                <label class="lb">Title</label>
                <input class="input" type="text" name="title" maxlength="150" value="{{ old('title') }}" placeholder="e.g. Cell Structure Slides" required>

                <label class="lb">Description <span style="font-weight:600;color:var(--muted)">(optional)</span></label>
                <textarea class="input" name="description" maxlength="1000" placeholder="Short explanation for students">{{ old('description') }}</textarea>

                <div id="fileField">
                    <label class="lb">File</label>
                    <label class="drop" id="drop">
                        <div class="big">📤</div>
                        <b>Click or drag a file here</b>
                        <small>PDF, DOC, PPT, XLS, ZIP, JPG, PNG · max 10 MB</small>
                        <input type="file" name="file" id="fileInput">
                    </label>
                    <div class="picked" id="picked"></div>
                </div>

                <div id="videoField" style="display:none">
                    <label class="lb">YouTube link</label>
                    <input class="input" type="url" name="video_url" id="videoUrl" value="{{ old('video_url') }}" placeholder="https://www.youtube.com/watch?v=...">
                    <div class="hint">The video will be embedded and played inside the website.</div>
                    <div class="preview" id="preview"><img id="previewImg" alt=""><span>▶</span></div>
                </div>

                <button class="submit" type="submit">Save Material</button>
            </form>
        </div>

        {{-- ========== LIST ========== --}}
        <div>
            <div class="list-head">
                <h2>{{ $current['emoji'] }} {{ $current['subject'] }} Materials</h2>
                <span class="pill">{{ $materials->count() }} items</span>
            </div>

            @forelse ($meetings as $no => $items)
                <div class="meeting">
                    <div class="meeting-h"><span class="m-num">Meeting {{ $no }}</span> {{ $items->count() }} item(s)</div>
                    @foreach ($items as $m)
                        <div class="item">
                            @if ($m->is_video)
                                <div class="i-icon video">▶</div>
                            @else
                                <div class="i-icon file">{{ $m->file_extension }}</div>
                            @endif
                            <div class="i-body">
                                <div class="i-title">{{ $m->title }}</div>
                                @if ($m->description)<div class="i-desc">{{ $m->description }}</div>@endif
                                <div class="i-meta">
                                    @if ($m->is_video)
                                        YouTube · {{ $m->video_url }}
                                    @else
                                        {{ $m->file_name }} · {{ $m->file_size_label }}
                                        @unless ($m->file_exists)<span class="warn">FILE MISSING</span>@endunless
                                    @endif
                                </div>
                            </div>
                            <div class="acts">
                                <button type="button" class="b-edit js-edit"
                                        data-id="{{ $m->id }}"
                                        data-title="{{ $m->title }}"
                                        data-desc="{{ $m->description }}"
                                        data-meeting="{{ $m->meeting_number }}"
                                        data-type="{{ $m->material_type }}"
                                        data-video="{{ $m->video_url }}"
                                        data-file="{{ $m->file_name }}">✏️ Edit</button>
                                <form method="POST" action="{{ route('teacher.materials.destroy', $m) }}" class="js-del" data-title="{{ $m->title }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="b-del">🗑 Delete</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @empty
                <div class="empty">📭 No materials yet. Use the form to add the first one.</div>
            @endforelse
        </div>
    </div>
</main>

{{-- ========== EDIT MODAL ========== --}}
<div class="modal" id="editModal">
    <div class="modal-box">
        <h3>✏️ Edit Material</h3>
        <p class="sub" style="color:var(--muted);font-size:13.5px" id="editType"></p>
        <form method="POST" id="editForm" enctype="multipart/form-data" data-url="{{ route('teacher.materials.update', '__ID__') }}">
            @csrf @method('PUT')
            <label class="lb">Meeting number</label>
            <input class="input" type="number" name="meeting_number" id="eMeeting" min="1" max="60" required>
            <label class="lb">Title</label>
            <input class="input" type="text" name="title" id="eTitle" maxlength="150" required>
            <label class="lb">Description</label>
            <textarea class="input" name="description" id="eDesc" maxlength="1000"></textarea>

            <div id="eVideoBox" style="display:none">
                <label class="lb">YouTube link</label>
                <input class="input" type="url" name="video_url" id="eVideo">
            </div>
            <div id="eFileBox" style="display:none">
                <label class="lb">Replace file <span style="font-weight:600;color:var(--muted)">(optional)</span></label>
                <input class="input" type="file" name="file" id="eFile">
                <div class="hint" id="eCurrent"></div>
            </div>

            <div class="row-btns">
                <button type="button" class="cancel" id="eCancel">Cancel</button>
                <button type="submit" class="submit">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var MAX = 10 * 1024 * 1024;
    var ALLOWED = ['pdf','doc','docx','ppt','pptx','xls','xlsx','zip','jpg','jpeg','png'];

    var typeInput = document.getElementById('typeInput');
    var fileField = document.getElementById('fileField');
    var videoField = document.getElementById('videoField');
    var fileInput = document.getElementById('fileInput');
    var picked = document.getElementById('picked');
    var videoUrl = document.getElementById('videoUrl');

    /* ----- Toggle File / Video ----- */
    function setType(t) {
        typeInput.value = t;
        document.querySelectorAll('#seg button').forEach(function (b) {
            b.classList.toggle('on', b.getAttribute('data-type') === t);
        });
        fileField.style.display = t === 'file' ? '' : 'none';
        videoField.style.display = t === 'video' ? '' : 'none';
        if (t === 'video') { fileInput.value = ''; picked.textContent = ''; } else { videoUrl.value = ''; updatePreview(); }
    }
    document.querySelectorAll('#seg button').forEach(function (b) {
        b.addEventListener('click', function () { setType(b.getAttribute('data-type')); });
    });
    setType(typeInput.value === 'video' ? 'video' : 'file');

    /* ----- File picker with client-side check ----- */
    function checkFile(file) {
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ALLOWED.indexOf(ext) === -1) { return 'File type ".' + ext + '" is not allowed.'; }
        if (file.size > MAX) { return 'File is too large (' + (file.size / 1048576).toFixed(1) + ' MB). Maximum is 10 MB.'; }
        return null;
    }
    function showPicked() {
        var f = fileInput.files[0];
        if (!f) { picked.textContent = ''; return; }
        var err = checkFile(f);
        picked.classList.toggle('bad', !!err);
        picked.textContent = err ? ('❌ ' + err) : ('✅ ' + f.name + ' (' + (f.size / 1048576).toFixed(2) + ' MB)');
    }
    fileInput.addEventListener('change', showPicked);

    var drop = document.getElementById('drop');
    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
    });
    drop.addEventListener('drop', function (e) {
        if (e.dataTransfer.files.length) { fileInput.files = e.dataTransfer.files; showPicked(); }
    });

    /* Server validation stays the source of truth; client check only warns early */

    /* ----- YouTube preview ----- */
    function ytId(url) {
        var m = (url || '').match(/(?:youtu\.be\/|v=|embed\/)([A-Za-z0-9_-]{11})/);
        return m ? m[1] : null;
    }
    function updatePreview() {
        var id = ytId(videoUrl.value);
        var box = document.getElementById('preview');
        if (id) {
            document.getElementById('previewImg').src = 'https://img.youtube.com/vi/' + id + '/hqdefault.jpg';
            box.style.display = 'block';
        } else { box.style.display = 'none'; }
    }
    videoUrl.addEventListener('input', updatePreview);
    updatePreview();

    /* ----- Edit modal ----- */
    var modal = document.getElementById('editModal');
    var form = document.getElementById('editForm');
    document.querySelectorAll('.js-edit').forEach(function (b) {
        b.addEventListener('click', function () {
            var isVideo = b.getAttribute('data-type') === 'video';
            form.action = form.getAttribute('data-url').replace('__ID__', b.getAttribute('data-id'));
            document.getElementById('eTitle').value = b.getAttribute('data-title');
            document.getElementById('eDesc').value = b.getAttribute('data-desc') || '';
            document.getElementById('eMeeting').value = b.getAttribute('data-meeting');
            document.getElementById('eVideoBox').style.display = isVideo ? '' : 'none';
            document.getElementById('eFileBox').style.display = isVideo ? 'none' : '';
            document.getElementById('eVideo').value = b.getAttribute('data-video') || '';
            document.getElementById('eVideo').disabled = !isVideo;
            document.getElementById('eFile').disabled = isVideo;
            document.getElementById('eFile').value = '';
            document.getElementById('eCurrent').textContent = isVideo ? '' : ('Current file: ' + (b.getAttribute('data-file') || '-'));
            document.getElementById('editType').textContent = isVideo ? 'Type: YouTube video' : 'Type: File';
            modal.classList.add('open');
        });
    });
    document.getElementById('eCancel').addEventListener('click', function () { modal.classList.remove('open'); });
    modal.addEventListener('click', function (e) { if (e.target === modal) { modal.classList.remove('open'); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { modal.classList.remove('open'); } });

    /* ----- Delete confirm ----- */
    document.querySelectorAll('.js-del').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (!confirm('Delete "' + f.getAttribute('data-title') + '"? This cannot be undone.')) { e.preventDefault(); }
        });
    });
})();
</script>
</body>
</html>