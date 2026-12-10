function Jalankan($perintah) {
    Invoke-Expression $perintah
    if ($LASTEXITCODE -ne 0) { Write-Host "Gagal: $perintah" -ForegroundColor Red; exit 1 }
}
Jalankan "composer install"
if (-not (Test-Path .env)) { Copy-Item .env.example .env; Jalankan "php artisan key:generate" }
Jalankan "php artisan migrate --seed"
Jalankan "php artisan storage:link"
Jalankan "npm install"
Jalankan "npm run build"
Jalankan "php artisan serve"
