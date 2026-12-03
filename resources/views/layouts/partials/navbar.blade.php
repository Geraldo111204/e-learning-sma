@php
    $items = config('menu.' . auth()->user()->role, []);
@endphp

<nav class="flex gap-2.5 overflow-x-auto pt-1">
    @foreach ($items as $item)
        @if (Route::has($item['route']))
            @php $active = request()->routeIs($item['match'] ?? $item['route']); @endphp
            <a href="{{ route($item['route']) }}"
               class="shrink-0 px-4 py-2 rounded-full text-[14.5px] font-bold {{ $active ? 'bg-[#5b4fe0] text-white shadow-[0_6px_16px_rgba(91,79,224,.35)]' : 'bg-white text-[#1f2540] shadow-[0_2px_8px_rgba(40,50,110,.06)] hover:bg-[#eeecff]' }}">
                {{ $item['label'] }}
            </a>
        @else
            <span class="shrink-0 px-4 py-2 rounded-full text-[14.5px] font-bold bg-white/60 text-[#6b7394] cursor-not-allowed">
                {{ $item['label'] }} <small class="text-[11px]">(segera)</small>
            </span>
        @endif
    @endforeach
</nav>