@props(['pad' => true])
<div {{ $attributes->merge(['class' => 'card '.($pad ? '' : '!p-0')]) }}>{{ $slot }}</div>
