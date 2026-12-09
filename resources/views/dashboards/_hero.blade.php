<div class="mb-5 overflow-hidden rounded-2xl bg-gradient-to-r from-[#171a33] via-[#262a5c] to-[#4f46e5] px-7 py-6 text-white">
    <p class="text-[13px] text-white/60">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
    <h2 class="mt-1 text-2xl font-extrabold tracking-tight">Halo, {{ auth()->user()->name }}</h2>
    <p class="mt-1 text-sm text-white/80">{{ $text }}</p>
</div>
