<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <div class="grid min-h-screen lg:grid-cols-2">
        <div class="hidden flex-col justify-between bg-gradient-to-br from-[#171a33] via-[#262a5c] to-[#4f46e5] p-12 text-white lg:flex">
            <div class="text-lg font-bold">LearnHub <span class="font-medium text-white/60">E-Learning SMA</span></div>
            <div>
                <h2 class="max-w-md text-4xl font-extrabold leading-tight tracking-tight">Belajar, tugas, dan nilai dalam satu tempat.</h2>
                <p class="mt-4 max-w-md text-white/70">Untuk admin, guru, dan siswa.</p>
            </div>
            <p class="text-sm text-white/50">Akun dibuat oleh admin sekolah.</p>
        </div>

        <div class="flex items-center justify-center p-6">
            <div class="w-full max-w-sm">
                <h1 class="text-2xl font-extrabold tracking-tight">Masuk</h1>
                <p class="mb-6 mt-1 text-sm text-muted">Gunakan email dan password dari sekolah.</p>

                <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="email" class="label">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input">
                        @error('email')
                            <p class="error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="password" class="label">Password</label>
                        <input id="password" name="password" type="password" required class="input">
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="remember" class="accent-brand"> Ingat saya
                        </label>
                        <a href="{{ route('password.request') }}" class="text-sm font-semibold text-brand hover:underline">Lupa password?</a>
                    </div>
                    <button type="submit" class="btn btn-primary w-full">Masuk</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
