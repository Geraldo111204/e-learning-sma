@extends('layouts.app')

@section('title', $title)

@section('content')
    <div class="rounded-[18px] p-8 text-white bg-gradient-to-r from-[#5b4fe0] to-[#8b7bff] shadow-[0_8px_24px_rgba(40,50,110,.08)]">
        <h2 class="text-2xl font-extrabold">Hi, {{ explode(' ', auth()->user()->name)[0] }}! &#128075;</h2>
        <p class="opacity-90">Selamat datang di dashboard {{ auth()->user()->role }}.</p>
    </div>
@endsection