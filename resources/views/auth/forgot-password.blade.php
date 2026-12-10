<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa Password | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <div class="flex min-h-screen items-center justify-center p-6">
        <div class="w-full max-w-sm">
            <h1 class="text-2xl font-extrabold tracking-tight">Lupa password</h1>
            <p class="mb-6 mt-1 text-sm text-muted">Masukkan email akunmu. Permintaan diteruskan ke admin sekolah, yang akan memberikan password sementara.</p>

            @if (session('status'))
                <div class="notice notice-success" role="status">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="notice notice-error" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('password.request.send') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="label">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input">
                </div>
                <button type="submit" class="btn btn-primary w-full">Kirim Permintaan</button>
            </form>

            <p class="mt-5 text-center text-sm"><a href="{{ route('login') }}" class="font-semibold text-brand hover:underline">&larr; Kembali ke halaman masuk</a></p>
        </div>
    </div>
</body>
</html>
