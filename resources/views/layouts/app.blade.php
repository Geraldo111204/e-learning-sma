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
<body class="min-h-screen bg-[#f6f7fb] text-[#1f2540] antialiased" style="font-family: 'Plus Jakarta Sans', system-ui, sans-serif;">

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
        </header>

        <main class="mx-auto max-w-[1180px] px-5 pb-16 pt-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-xl border border-[#b7ead8] bg-[#ecfbf5] px-4 py-3 text-sm font-semibold text-[#05694c]">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-xl border border-[#ffc9cb] bg-[#fff0f0] px-4 py-3 text-sm font-semibold text-[#a4161a]">{{ session('error') }}</div>
            @endif

            @yield('content')
        </main>
    </div>

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('-translate-x-full');
            document.getElementById('sidebar-overlay').classList.toggle('hidden');
        }
    </script>
    @stack('scripts')
</body>
</html>