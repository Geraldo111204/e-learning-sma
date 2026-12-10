<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">

    <div id="sidebar-overlay" class="fixed inset-0 z-30 hidden bg-black/40 lg:hidden" onclick="toggleSidebar()"></div>

    @include('layouts.partials.sidebar')

    <div class="lg:pl-64">
        <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-[#e6e9f4] bg-white/95 px-5 backdrop-blur lg:px-8">
            <button type="button" onclick="toggleSidebar()" aria-label="Buka menu" class="cursor-pointer rounded-lg border border-[#e6e9f4] p-2 lg:hidden">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="min-w-0">
                <h1 class="truncate text-lg font-bold leading-tight">@yield('title', 'Beranda')</h1>
                @hasSection('subtitle')
                    <p class="truncate text-[13px] text-[#6b7394]">@yield('subtitle')</p>
                @endif
            </div>

            @auth
                <a href="{{ route('notices.index') }}" class="relative ml-auto shrink-0 rounded-lg border border-[#e6e9f4] p-2 hover:bg-canvas"
                   aria-label="Pemberitahuan{{ ($unreadNotices ?? 0) > 0 ? ', '.$unreadNotices.' belum dibaca' : '' }}">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4a2 2 0 01-.6-1.4V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0m6 0H9"/></svg>
                    @if (($unreadNotices ?? 0) > 0)
                        <span class="absolute -right-1.5 -top-1.5 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-[#c92a2f] px-1 text-[10px] font-bold text-white">{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>
                    @endif
                </a>
            @endauth
        </header>

        <main class="mx-auto max-w-[1180px] px-5 pb-16 pt-6 lg:px-8">
            @include('layouts.partials.flash')

            @yield('content')
        </main>
    </div>

    @include('layouts.partials.confirm')

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('-translate-x-full');
            document.getElementById('sidebar-overlay').classList.toggle('hidden');
        }
    </script>
    @stack('scripts')
</body>
</html>
