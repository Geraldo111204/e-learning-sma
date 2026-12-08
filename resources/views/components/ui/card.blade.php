@props(['pad' => true])
<div {{ $attributes->merge(['class' => 'rounded-[18px] border border-[#e6e9f4] bg-white shadow-[0_8px_24px_rgba(40,50,110,.08)] '.($pad ? 'p-6' : '')]) }}>{{ $slot }}</div>