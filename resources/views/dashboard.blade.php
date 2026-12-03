@extends('layouts.app')

@section('title', $title)

@section('content')
    <div class="bg-white rounded-lg shadow p-6">
        <p>Halo, {{ auth()->user()->name }}. Selamat datang di dashboard {{ auth()->user()->role }}.</p>
    </div>
@endsection