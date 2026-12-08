@props(['variant' => 'soft', 'href' => null, 'type' => 'button'])
@php
    $variants = [
        'primary' => 'rounded-[14px] px-4 py-2.5 text-sm text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)]',
        'soft' => 'rounded-[10px] px-3.5 py-2 text-[13px] bg-[#eeecff] text-[#5b4fe0]',
        'success' => 'rounded-[10px] px-3.5 py-2 text-[13px] bg-[#dcf8ee] text-[#05694c]',
        'danger' => 'rounded-[10px] px-3.5 py-2 text-[13px] bg-[#ffe3e4] text-[#e5383b]',
    ];
    $classes = 'inline-block cursor-pointer font-extrabold '.($variants[$variant] ?? $variants['soft']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif