@php
    $items = config('menu.' . auth()->user()->role, []);
@endphp

<nav class="space-y-1">
    @foreach ($items as $item)
        @if (Route::has($item['route']))
            <a href="{{ route($item['route']) }}"
               class="block rounded px-3 py-2 text-sm {{ request()->routeIs($item['match'] ?? $item['route']) ? 'bg-blue-600 text-white' : 'text-gray-300 hover:bg-gray-700' }}">
                {{ $item['label'] }}
            </a>
        @else
            <span class="block rounded px-3 py-2 text-sm text-gray-500 cursor-not-allowed">
                {{ $item['label'] }} <span class="text-xs">(segera)</span>
            </span>
        @endif
    @endforeach
</nav>