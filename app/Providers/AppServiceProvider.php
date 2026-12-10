<?php

namespace App\Providers;

use App\Models\Notice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // HTTPS dipaksa hanya bila APP_URL memang https, supaya sekolah tanpa HTTPS tidak rusak.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Di belakang proxy/load balancer: isi TRUSTED_PROXIES di .env.
        $proxies = config('app.trusted_proxies');
        if ($proxies && method_exists(TrustProxies::class, 'at')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', (string) $proxies)));
        }

        // Percobaan login dibatasi per kombinasi email dan IP (5 per menit).
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')) . '|' . $request->ip());
        });

        // Jumlah pemberitahuan belum dibaca untuk lonceng dan sidebar: satu query per halaman.
        View::composer('layouts.app', function ($view) {
            $count = 0;
            $user = auth()->user();

            if ($user) {
                try {
                    $count = Notice::where('recipient_id', $user->id)->whereNull('read_at')->count();
                } catch (\Throwable $e) {
                    $count = 0;
                }
            }

            $view->with('unreadNotices', $count);
        });
    }
}
