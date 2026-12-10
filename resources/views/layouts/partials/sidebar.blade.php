@php
    $user = auth()->user();
    $items = config('menu.' . $user->role, []);

    $icon = fn (string $route) => match (true) {
        str_contains($route, 'dashboard') => 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10',
        str_contains($route, 'notices') => 'M15 17h5l-1.4-1.4a2 2 0 01-.6-1.4V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0m6 0H9',
        str_contains($route, 'promotion') => 'M12 19V5M6 11l6-6 6 6',
        str_contains($route, 'users') => 'M16 20v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1M9.5 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7M21 20v-1a4 4 0 00-3-3.8M16 4.2a3.5 3.5 0 010 6.6',
        str_contains($route, 'teaching') => 'M4 5h16v11H4zM12 16v4M8 20h8',
        str_contains($route, 'academic') || str_contains($route, 'semester') => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        str_contains($route, 'classes') => 'M3 21h18M5 21V5l7-2 7 2v16M9 9h1M14 9h1M9 13h1M14 13h1M10 21v-4h4v4',
        str_contains($route, 'subjects') || str_contains($route, 'materials') => 'M12 6c-2-1.5-5-2-9-1v14c4-1 7-.5 9 1 2-1.5 5-2 9-1V5c-4-1-7-.5-9 1zM12 6v14',
        str_contains($route, 'quizzes') => 'M9 11l3 3 8-8M20 12v7a1 1 0 01-1 1H5a1 1 0 01-1-1V5a1 1 0 011-1h11',
        str_contains($route, 'assignments') => 'M9 4h6v3H9zM9 5H5v16h14V5h-4M9 12h6M9 16h4',
        str_contains($route, 'weights') => 'M4 7h10M18 7h2M4 17h4M12 17h8M16 5v4M10 15v4',
        str_contains($route, 'recap') || str_contains($route, 'grades') => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        default => 'M5 12h14M13 6l6 6-6 6',
    };
@endphp

<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-[#171a33] text-white transition-transform duration-200 lg:translate-x-0">
    <a href="/" class="flex h-16 shrink-0 items-center gap-3 border-b border-white/10 px-5">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-[#4f46e5]">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2 9l10-5 10 5-10 5zM6 11.5V16c3.5 3 8.5 3 12 0v-4.5M22 9v6"/></svg>
        </span>
        <span class="leading-tight">
            <span class="block text-[15px] font-bold">LearnHub</span>
            <span class="block text-[11px] text-white/50">E-Learning SMA</span>
        </span>
    </a>

    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
        @php $lastGroup = null; @endphp
        @foreach ($items as $item)
            @if (($item['group'] ?? null) !== $lastGroup)
                @php $lastGroup = $item['group'] ?? null; @endphp
                <p class="px-3 pb-1 pt-4 text-[11px] font-semibold uppercase tracking-wider text-white/40">{{ $lastGroup }}</p>
            @endif
            @php
                $exists = Route::has($item['route']);
                $active = $exists && request()->routeIs($item['match'] ?? $item['route']);
            @endphp
            <a @if ($exists) href="{{ route($item['route']) }}" @endif
               @if ($active) aria-current="page" @endif
               class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors {{ $active ? 'bg-[#4f46e5] text-white' : ($exists ? 'text-white/70 hover:bg-white/10 hover:text-white' : 'cursor-not-allowed text-white/30') }}">
                <svg class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon($item['route']) }}"/></svg>
                <span class="truncate">{{ $item['label'] }}</span>
                @if ($item['route'] === 'notices.index' && ($unreadNotices ?? 0) > 0)
                    <span class="ml-auto rounded-full bg-[#c92a2f] px-1.5 text-[11px] font-bold text-white">{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="shrink-0 border-t border-white/10 p-3">
        <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-white/10">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-white/10 text-sm font-bold">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
            <span class="min-w-0 leading-tight">
                <span class="block truncate text-sm font-semibold">{{ $user->name }}</span>
                <span class="block text-xs capitalize text-white/50">{{ $user->role }}</span>
            </span>
        </a>
        <form method="POST" action="{{ route('logout') }}" class="mt-2">
            @csrf
            <button type="submit" class="w-full cursor-pointer rounded-lg border border-white/15 px-3 py-2 text-sm font-semibold text-white/80 hover:bg-white/10 hover:text-white">Keluar</button>
        </form>
    </div>
</aside>
