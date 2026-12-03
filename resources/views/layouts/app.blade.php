<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-screen bg-[#f4f6fb] text-[#1f2540]" style="font-family: 'Nunito', system-ui, sans-serif;">

    <header class="sticky top-0 z-20 bg-white/90 backdrop-blur border-b border-[#e6e9f4]">
        <div class="max-w-[1180px] mx-auto px-5 py-3 flex items-center gap-3.5">
            <a href="/" class="flex items-center gap-2.5 font-extrabold text-xl text-[#5b4fe0]">
                <span class="w-[38px] h-[38px] rounded-xl bg-gradient-to-br from-[#5b4fe0] to-[#8b7bff] grid place-items-center text-xl">&#127891;</span>
                <span class="leading-tight">LearnHub<small class="block text-[11px] font-semibold text-[#6b7394]">E-Learning SMA</small></span>
            </a>
            <div class="flex-1"></div>
            <span class="hidden sm:inline-block bg-[#ffb703] text-[#5a3d00] font-extrabold text-xs px-3 py-1 rounded-full capitalize">{{ auth()->user()->role }}</span>
            <div class="flex items-center gap-2.5">
                <a href="{{ route('profile.edit') }}" title="Profil" class="w-9 h-9 rounded-full bg-[#eeecff] text-[#5b4fe0] font-extrabold grid place-items-center">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</a>
                <a href="{{ route('profile.edit') }}" class="hidden sm:block text-sm font-bold hover:text-[#5b4fe0]">{{ auth()->user()->name }}</a>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="bg-[#ffe3e4] text-[#e5383b] font-extrabold text-sm px-4 py-2 rounded-xl cursor-pointer">Keluar</button>
            </form>
        </div>
        <div class="max-w-[1180px] mx-auto px-5 pb-3">
            @include('layouts.partials.navbar')
        </div>
    </header>

    <main class="max-w-[1180px] mx-auto px-5 pt-6 pb-16">
        <div class="mb-4">
            <h1 class="text-[26px] font-extrabold">@yield('title')</h1>
            @hasSection('subtitle')
                <p class="text-[#6b7394]">@yield('subtitle')</p>
            @endif
        </div>

        @if (session('success'))
            <div class="mb-4 rounded-[14px] bg-[#dcf8ee] text-[#05694c] font-bold px-[18px] py-3.5">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-[14px] bg-[#ffe3e4] text-[#a4161a] font-bold px-[18px] py-3.5">{{ session('error') }}</div>
        @endif

        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>