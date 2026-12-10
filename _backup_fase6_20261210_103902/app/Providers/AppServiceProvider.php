<?php

namespace App\Providers;

use App\Models\Notice;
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
