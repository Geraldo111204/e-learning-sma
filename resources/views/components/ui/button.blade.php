@props(['variant' => 'soft', 'href' => null, 'type' => 'button'])
@php $classes = 'btn btn-'.($variant === 'success' ? 'soft' : $variant); @endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
