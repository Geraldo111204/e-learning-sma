@if (session('success') || session('status'))
    <div class="notice notice-success" role="status">{{ session('success') ?? session('status') }}</div>
@endif
@if (session('error'))
    <div class="notice notice-error" role="alert">{{ session('error') }}</div>
@endif
@if ($errors->any())
    <div class="notice notice-error" role="alert">
        @if ($errors->count() === 1)
            {{ $errors->first() }}
        @else
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
