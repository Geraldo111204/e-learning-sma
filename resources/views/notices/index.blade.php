@extends('layouts.app')

@section('title', 'Pemberitahuan')
@section('subtitle', 'Pesan dari admin dan sistem untukmu.')

@section('content')
    @php
        $badge = [
            'grade_reminder' => 'badge-warning',
            'student_warning' => 'badge-danger',
            'password_request' => 'badge-warning',
            'info' => 'badge-primary',
        ];
    @endphp

    <div class="card">
        <div class="card-head">
            <div class="flex flex-wrap items-center gap-1">
                <a href="{{ route('notices.index') }}" class="tab {{ $filter === 'all' ? 'tab-active' : '' }}">Semua</a>
                <a href="{{ route('notices.index', ['filter' => 'unread']) }}" class="tab {{ $filter === 'unread' ? 'tab-active' : '' }}">
                    Belum dibaca <span class="ml-1 text-muted">{{ $unread }}</span>
                </a>
            </div>
            @if ($unread > 0)
                <form method="POST" action="{{ route('notices.read-all') }}">
                    @csrf
                    <button type="submit" class="btn btn-soft btn-sm">Tandai semua dibaca</button>
                </form>
            @endif
        </div>

        @forelse ($notices as $notice)
            <div class="list-row items-start">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($notice->is_read)
                            <span class="h-2 w-2 shrink-0 rounded-full bg-brand" title="Belum dibaca"></span>
                        @endunless
                        <span class="{{ $notice->is_read ? 'font-semibold' : 'font-bold' }}">{{ $notice->title }}</span>
                        <span class="badge {{ $badge[$notice->type] ?? 'badge-muted' }}">{{ $notice->type_label }}</span>
                    </div>
                    @if ($notice->body)
                        <p class="mt-1 whitespace-pre-line text-sm text-muted">{{ $notice->body }}</p>
                    @endif
                    <p class="mt-1 text-[12.5px] text-muted">
                        {{ $notice->sender?->name ?? 'Sistem' }} &middot; {{ $notice->created_at->format('d M Y H:i') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    @if ($notice->safe_link)
                        <form method="POST" action="{{ route('notices.read', $notice) }}">
                            @csrf
                            <input type="hidden" name="open" value="1">
                            <button type="submit" class="btn btn-primary btn-sm">Buka</button>
                        </form>
                    @endif
                    @unless ($notice->is_read)
                        <form method="POST" action="{{ route('notices.read', $notice) }}">
                            @csrf
                            <button type="submit" class="btn btn-ghost btn-sm">Tandai dibaca</button>
                        </form>
                    @endunless
                </div>
            </div>
        @empty
            <p class="empty">
                @if ($filter === 'unread')
                    Tidak ada pemberitahuan yang belum dibaca.
                @else
                    Belum ada pemberitahuan.
                @endif
            </p>
        @endforelse

        <div class="mt-4">{{ $notices->links() }}</div>
    </div>
@endsection
