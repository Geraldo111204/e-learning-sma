<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ganti Password | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <div class="flex min-h-screen items-center justify-center p-6">
        <div class="w-full max-w-sm">
            <h1 class="text-2xl font-extrabold tracking-tight">Ganti password</h1>
            <p class="mb-6 mt-1 text-sm text-muted">Demi keamanan, ganti password awal dari sekolah sebelum melanjutkan.</p>

            @if ($errors->any())
                <div class="notice notice-error" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('password.force.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label for="current_password" class="label">Password lama</label>
                    <input id="current_password" name="current_password" type="password" required autofocus autocomplete="current-password" class="input">
                </div>
                <div>
                    <label for="password" class="label">Password baru</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" class="input">
                    <p class="hint">Minimal 8 karakter dan berbeda dari password lama.</p>
                </div>
                <div>
                    <label for="password_confirmation" class="label">Konfirmasi password baru</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
                </div>
                <button type="submit" class="btn btn-primary w-full">Simpan Password</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-4">
                @csrf
                <button type="submit" class="btn btn-ghost w-full">Keluar</button>
            </form>
        </div>
    </div>
</body>
</html>
