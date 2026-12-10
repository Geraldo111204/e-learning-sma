@extends('layouts.app')

@section('title', 'Materi')
@section('subtitle', 'Unggah berkas atau tautan video untuk tiap pertemuan.')

@section('content')
    <div class="mb-4 flex gap-1 overflow-x-auto">
        @foreach ($courses as $course)
            <a href="{{ route('teacher.materials.index', ['subject' => $course['id']]) }}" class="tab {{ $course['id'] === $current['id'] ? 'tab-active' : '' }}">
                {{ $course['subject'] }} &middot; {{ $course['class'] }} <span class="ml-1 text-muted">{{ $counts[$course['id']] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <div class="grid gap-5 lg:grid-cols-5">
        <form method="POST" action="{{ route('teacher.materials.store') }}" enctype="multipart/form-data" class="card space-y-4 self-start lg:col-span-2">
            @csrf
            <input type="hidden" name="teaching_assignment_id" value="{{ $current['id'] }}">
            <h2 class="card-title">Tambah materi</h2>
            <div>
                <label class="label">Jenis</label>
                <select name="material_type" class="input" id="material-type">
                    <option value="file" @selected(old('material_type') !== 'video')>Berkas</option>
                    <option value="video" @selected(old('material_type') === 'video')>Video YouTube</option>
                </select>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <label class="label">Pertemuan<input type="number" name="meeting_number" min="1" max="60" value="{{ old('meeting_number', $nextMeeting) }}" class="input mt-1.5" required></label>
                <label class="label col-span-2">Judul<input type="text" name="title" maxlength="150" value="{{ old('title') }}" class="input mt-1.5" required></label>
            </div>
            <div>
                <label class="label">Deskripsi (opsional)</label>
                <textarea name="description" rows="2" maxlength="1000" class="input">{{ old('description') }}</textarea>
            </div>
            <div id="file-field">
                <label class="label">Berkas</label>
                <input type="file" name="file" class="input">
                <p class="hint">PDF, Word, PowerPoint, Excel, ZIP, gambar, atau TXT. Maksimal 10 MB.</p>
            </div>
            <div id="video-field" hidden>
                <label class="label">Tautan YouTube</label>
                <input type="url" name="video_url" value="{{ old('video_url') }}" class="input" placeholder="https://www.youtube.com/watch?v=...">
            </div>
            <button type="submit" class="btn btn-primary w-full">Simpan Materi</button>
        </form>

        <div class="space-y-4 lg:col-span-3">
            @forelse ($meetings as $number => $items)
                <div class="card">
                    <h3 class="card-title mb-3">Pertemuan {{ $number }}</h3>
                    @foreach ($items as $material)
                        <div class="border-b border-line py-3 last:border-0">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="font-semibold">
                                        <span class="badge {{ $material->is_video ? 'badge-danger' : 'badge-primary' }} mr-1">{{ $material->is_video ? 'VIDEO' : $material->file_extension }}</span>
                                        {{ $material->title }}
                                    </div>
                                    @if ($material->description)
                                        <div class="text-[13px] text-muted">{{ $material->description }}</div>
                                    @endif
                                    <div class="break-all text-[12.5px] text-muted">
                                        @if ($material->is_video)
                                            {{ $material->video_url }}
                                        @else
                                            {{ $material->file_name }} &middot; {{ $material->file_size_label }}
                                            @unless ($material->file_exists)
                                                <span class="badge badge-warning">Berkas hilang</span>
                                            @endunless
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if ($material->is_video)
                                        <a href="{{ $material->video_url }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Buka</a>
                                    @elseif ($material->file_exists)
                                        <a href="{{ route('teacher.materials.download', $material) }}" class="btn btn-ghost btn-sm">Unduh</a>
                                    @endif
                                    <form method="POST" action="{{ route('teacher.materials.destroy', $material) }}" data-confirm="Hapus materi {{ $material->title }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </div>
                            <details class="mt-1 text-sm">
                                <summary class="cursor-pointer font-semibold text-brand">Ubah</summary>
                                <form method="POST" action="{{ route('teacher.materials.update', $material) }}" enctype="multipart/form-data" class="mt-3 space-y-3 rounded-xl bg-canvas p-4">
                                    @csrf
                                    @method('PUT')
                                    <div class="grid grid-cols-3 gap-3">
                                        <label class="label">Pertemuan<input type="number" name="meeting_number" min="1" max="60" value="{{ $material->meeting_number }}" class="input mt-1.5" required></label>
                                        <label class="label col-span-2">Judul<input type="text" name="title" maxlength="150" value="{{ $material->title }}" class="input mt-1.5" required></label>
                                    </div>
                                    <textarea name="description" rows="2" maxlength="1000" class="input" placeholder="Deskripsi">{{ $material->description }}</textarea>
                                    @if ($material->is_video)
                                        <input type="url" name="video_url" value="{{ $material->video_url }}" class="input" required>
                                    @else
                                        <label class="label">Ganti berkas (opsional)<input type="file" name="file" class="input mt-1.5"></label>
                                    @endif
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                                </form>
                            </details>
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="empty">Belum ada materi untuk mapel ini.</p>
            @endforelse
        </div>
    </div>

    <script>
        (function () {
            var type = document.getElementById('material-type');
            function sync() {
                document.getElementById('file-field').hidden = type.value !== 'file';
                document.getElementById('video-field').hidden = type.value !== 'video';
            }
            type.addEventListener('change', sync);
            sync();
        })();
    </script>
@endsection
