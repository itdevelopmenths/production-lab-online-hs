<?php

namespace App\Providers;

use App\Services\Qa\QaClock;
use App\Services\SidebarCounterService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(QaClock::class);

        // Cek password bocor (Password::uncompromised) menunggu 30 detik secara bawaan; cukup 5.
        // Pakai extend: provider validasi bersifat deferred dan akan menimpa binding biasa.
        $this->app->extend(UncompromisedVerifier::class, fn ($verifier, $app) => new NotPwnedVerifier($app[HttpFactory::class], 5));
    }

    public function boot(): void
    {
        // Tanpa subsetting, tiap PDF menanam font DejaVu utuh (sekitar 1,2 MB).
        // Diatur di sini karena config/dompdf.php sebagian akan membuang opsi lain dari paket.
        config(['dompdf.options.enable_font_subsetting' => true]);

        $this->batasiPerIp('login', 20);
        $this->batasiPerIp('lupa-password', 5);
        $this->batasiPerIp('reset-password', 5);

        // Ganti password: batas per user (bukan IP), supaya password lama tidak bisa ditebak dari akun yang sedang dipakai.
        RateLimiter::for('ganti-password', fn (Request $request) => Limit::perMinute(5)
            ->by('user:'.($request->user()?->id ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => back()
                ->withErrors(['current_password' => "Terlalu banyak percobaan. Coba lagi dalam {$headers['Retry-After']} detik."])
                ->withInput($request->only('_form'))));

        // Dari APP_URL, bukan header Host, supaya link di email tidak bisa dibelokkan ke domain lain.
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));

        // QA Clock: terapkan offset waktu di console (artisan, scheduler) dan sebelum tiap job queue.
        // No-op bila APP_ENV bukan local (termasuk saat test).
        if ($this->app->runningInConsole()) {
            app(QaClock::class)->apply();
        }
        // looping: dipicu tiap siklus polling worker (termasuk saat idle), before: sebelum tiap job.
        Queue::looping(fn () => app(QaClock::class)->apply());
        Queue::before(fn () => app(QaClock::class)->apply());

        // Badge sidebar: jumlah dokumen yang belum selesai per modul.
        View::composer('components.app-layout', function ($view) {
            $user = auth()->user();
            $view->with('navCounts', $user ? app(SidebarCounterService::class)->untuk($user) : []);
        });

        // Force HTTPS in production / behind proxy
        if (config('app.env') !== 'local' || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
            URL::forceScheme('https');
        }

        // Wewenang semua peran (termasuk manager) dikelola dinamis lewat editor peran.
        Gate::before(function ($user, $ability) {
            if (! is_string($ability)) {
                return null;
            }

            static $activeChecks = [];
            if (isset($activeChecks[$ability])) {
                return null;
            }

            $abilityAliases = [
                // Granular Request <- exact | global request | legacy rt
                'request.bahan.create' => ['request.bahan.create', 'request.create', 'rt.create'],
                'request.produk_jadi.create' => ['request.produk_jadi.create', 'request.create', 'rt.create'],

                // Granular Transfer <- exact | global transfer | legacy rt
                'transfer.bahan.create' => ['transfer.bahan.create', 'transfer.create', 'rt.create'],
                'transfer.bahan.ship' => ['transfer.bahan.ship', 'transfer.ship', 'rt.ship'],
                'transfer.bahan.receive' => ['transfer.bahan.receive', 'transfer.receive', 'rt.receive'],
                'transfer.produk_jadi.create' => ['transfer.produk_jadi.create', 'transfer.create', 'rt.create'],
                'transfer.produk_jadi.ship' => ['transfer.produk_jadi.ship', 'transfer.ship', 'rt.ship'],
                'transfer.produk_jadi.receive' => ['transfer.produk_jadi.receive', 'transfer.receive', 'rt.receive'],

                // Module-level Request (never leaks into Transfer)
                'request.view' => ['request.view', 'rt.view'],
                'request.create' => ['request.create', 'request.bahan.create', 'request.produk_jadi.create', 'rt.create'],
                'request.submit' => ['request.submit', 'rt.submit'],
                'request.approve' => ['request.approve', 'rt.approve'],
                'request.cancel' => ['request.cancel', 'rt.cancel'],

                // Module-level Transfer (never leaks from Request)
                'transfer.view' => ['transfer.view', 'rt.view'],
                'transfer.create' => ['transfer.create', 'transfer.bahan.create', 'transfer.produk_jadi.create', 'rt.create'],
                'transfer.ship' => ['transfer.ship', 'transfer.bahan.ship', 'transfer.produk_jadi.ship', 'rt.ship'],
                'transfer.receive' => ['transfer.receive', 'transfer.bahan.receive', 'transfer.produk_jadi.receive', 'rt.receive'],
                'transfer.cancel' => ['transfer.cancel', 'rt.cancel'],

                // Granular Produk (menu Bahan Baku & Kemasan / Produk Jadi) <- exact | global produk
                'produk.bahan.view' => ['produk.bahan.view', 'produk.view'],
                'produk.bahan.create' => ['produk.bahan.create', 'produk.create'],
                'produk.bahan.edit' => ['produk.bahan.edit', 'produk.edit'],
                'produk.bahan.delete' => ['produk.bahan.delete', 'produk.delete'],
                'produk.produk_jadi.view' => ['produk.produk_jadi.view', 'produk.view'],
                'produk.produk_jadi.create' => ['produk.produk_jadi.create', 'produk.create'],
                'produk.produk_jadi.edit' => ['produk.produk_jadi.edit', 'produk.edit'],
                'produk.produk_jadi.delete' => ['produk.produk_jadi.delete', 'produk.delete'],

                // Module-level Produk <- global | salah satu kelompok
                'produk.view' => ['produk.view', 'produk.bahan.view', 'produk.produk_jadi.view'],
                'produk.create' => ['produk.create', 'produk.bahan.create', 'produk.produk_jadi.create'],
                'produk.edit' => ['produk.edit', 'produk.bahan.edit', 'produk.produk_jadi.edit'],
                'produk.delete' => ['produk.delete', 'produk.bahan.delete', 'produk.produk_jadi.delete'],

                // Kategori & Varian dulu menumpang izin produk.* (role lama tetap punya akses)
                'kategori.view' => ['kategori.view', 'produk.view'],
                'kategori.create' => ['kategori.create', 'produk.create'],
                'kategori.edit' => ['kategori.edit', 'produk.edit'],
                'kategori.delete' => ['kategori.delete', 'produk.delete'],
                'varian.view' => ['varian.view', 'produk.view'],
                'varian.create' => ['varian.create', 'produk.create'],
                'varian.edit' => ['varian.edit', 'produk.edit'],
                'varian.delete' => ['varian.delete', 'produk.delete'],

                // Klasifikasi ABC dulu menumpang izin analisa.*
                'klasifikasi_abc.view' => ['klasifikasi_abc.view', 'analisa.view'],
                'klasifikasi_abc.manage' => ['klasifikasi_abc.manage', 'analisa.manage'],

                // Log Pergerakan Stok dulu menumpang stok.view
                'stok.log.view' => ['stok.log.view', 'stok.view'],

                // Legacy rt.* compatibility
                'rt.view' => ['rt.view', 'request.view', 'transfer.view'],
                'rt.create' => [
                    'rt.create',
                    'request.create', 'request.bahan.create', 'request.produk_jadi.create',
                    'transfer.create', 'transfer.bahan.create', 'transfer.produk_jadi.create',
                ],
                'rt.submit' => ['rt.submit', 'request.submit'],
                'rt.approve' => ['rt.approve', 'request.approve'],
                'rt.ship' => ['rt.ship', 'transfer.ship', 'transfer.bahan.ship', 'transfer.produk_jadi.ship'],
                'rt.receive' => ['rt.receive', 'transfer.receive', 'transfer.bahan.receive', 'transfer.produk_jadi.receive'],
                'rt.cancel' => ['rt.cancel', 'request.cancel', 'transfer.cancel'],
            ];

            if (! isset($abilityAliases[$ability])) {
                return null;
            }

            $activeChecks[$ability] = true;
            try {
                foreach ($abilityAliases[$ability] as $candidate) {
                    $matched = method_exists($user, 'checkPermissionTo')
                        ? $user->checkPermissionTo($candidate)
                        : $user->can($candidate);

                    if ($matched) {
                        return true;
                    }
                }
            } finally {
                unset($activeChecks[$ability]);
            }

            return null;
        });

        // N+1 prevention in non-production
        Model::preventLazyLoading(! app()->isProduction());

        // Slow query monitoring in local development (> 100ms)
        if ($this->app->environment('local')) {
            DB::listen(function ($query) {
                if ($query->time > 100) {
                    Log::warning('SLOW QUERY DETECTED', [
                        'sql' => $query->sql,
                        'bindings' => $query->bindings,
                        'time' => $query->time.'ms',
                    ]);
                }
            });
        }
    }

    /** Limiter per IP untuk form tamu: kembali ke form dengan pesan, bukan halaman 429. */
    private function batasiPerIp(string $nama, int $perMenit): void
    {
        RateLimiter::for($nama, fn (Request $request) => Limit::perMinute($perMenit)
            ->by($request->ip())
            ->response(fn (Request $request, array $headers) => back()
                ->withErrors(['email' => "Terlalu banyak percobaan. Coba lagi dalam {$headers['Retry-After']} detik."])
                ->withInput($request->only('email'))));
    }
}
