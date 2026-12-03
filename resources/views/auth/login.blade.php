<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | LearnHub SMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f4f6fb] text-[#1f2540] flex items-center justify-center p-4" style="font-family: 'Nunito', system-ui, sans-serif;">
    <div class="w-full max-w-sm bg-white rounded-[18px] border border-[#e6e9f4] shadow-[0_8px_24px_rgba(40,50,110,.08)] p-8">
        <div class="flex flex-col items-center mb-6">
            <span class="w-14 h-14 rounded-2xl bg-gradient-to-br from-[#5b4fe0] to-[#8b7bff] grid place-items-center text-3xl">&#127891;</span>
            <h1 class="mt-3 text-xl font-extrabold text-[#5b4fe0]">LearnHub</h1>
            <p class="text-sm text-[#6b7394]">E-Learning SMA</p>
        </div>

        <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-[13.5px] font-extrabold mb-1">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
                @error('email')
                    <p class="text-sm text-[#e5383b] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-[13.5px] font-extrabold mb-1">Password</label>
                <input id="password" name="password" type="password" required
                       class="w-full rounded-xl border-2 border-[#e6e9f4] px-3.5 py-2.5 outline-none focus:border-[#5b4fe0]">
            </div>

            <label class="flex items-center gap-2 text-sm font-semibold">
                <input type="checkbox" name="remember"> Ingat saya
            </label>

            <button type="submit"
                    class="w-full rounded-[14px] py-3 font-extrabold text-white bg-gradient-to-r from-[#5b4fe0] to-[#7a6cff] shadow-[0_6px_16px_rgba(91,79,224,.35)] hover:brightness-105 cursor-pointer">
                Masuk
            </button>
        </form>
    </div>
</body>
</html>