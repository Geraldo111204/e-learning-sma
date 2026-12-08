@props(['variant' => 'muted'])
@php
    $variants = [
        'success' => 'bg-[#dcf8ee] text-[#05694c]',
        'muted' => 'bg-[#f4f6fb] text-[#6b7394]',
        'primary' => 'bg-[#eeecff] text-[#5b4fe0]',
        'warning' => 'bg-[#fff1d6] text-[#8a5a00]',
        'danger' => 'bg-[#ffe3e4] text-[#e5383b]',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-block rounded-lg px-2.5 py-0.5 text-[12px] font-extrabold '.($variants[$variant] ?? $variants['muted'])]) }}>{{ $slot }}</span>