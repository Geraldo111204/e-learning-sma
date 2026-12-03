<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') - E-Learning SMA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 text-gray-900">
    <div class="flex min-h-screen">

        <aside class="w-64 shrink-0 bg-gray-900 text-white flex flex-col">
            <div class="px-6 py-5 border-b border-gray-700">
                <div class="text-lg font-semibold">E-Learning SMA</div>
                <div class="text-xs text-gray-400 capitalize">{{ auth()->user()->role }}</div>
            </div>
            <div class="flex-1 p-4">
                @include('layouts.partials.sidebar')
            </div>
        </aside>

        <div class="flex-1 flex flex-col min-w-0">
            <header class="bg-white border-b px-8 py-4 flex items-center justify-between">
                <h1 class="text-xl font-semibold">@yield('title')</h1>
                <div class="flex items-center gap-4">
                    <span class="text-sm">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-sm text-red-600 hover:underline">Keluar</button>
                    </form>
                </div>
            </header>

            <main class="flex-1 p-8">
                @if (session('success'))
                    <div class="mb-4 rounded bg-green-100 text-green-800 px-4 py-3 text-sm">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="mb-4 rounded bg-red-100 text-red-800 px-4 py-3 text-sm">{{ session('error') }}</div>
                @endif

                @yield('content')
            </main>
        </div>

    </div>
</body>
</html>