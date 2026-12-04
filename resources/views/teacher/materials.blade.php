<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Teacher Mode | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/materials.css') }}">
</head>
<body>

<header class="topbar">
    <div class="topbar-in">
        <div class="logo"><div class="logo-mark">🎓</div> LearnHub</div>
        <span class="mode">👩‍🏫 TEACHER MODE</span>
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