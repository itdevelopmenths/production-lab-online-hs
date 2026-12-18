<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

// Bukan defer() global: ekstensi Swoole, bila terpasang, punya fungsi bernama sama yang menimpa helper Laravel.
use function Illuminate\Support\defer;

class LupaPasswordController extends Controller
{
    public function create(Request $request): View
    {
        $user = $request->user();

        if ($user) {
            // Halaman ini juga dibuka dari modal Ganti Password. Halaman asalnya diingat di sesi, karena setelah
            // kirim email "halaman sebelumnya" adalah halaman ini sendiri.
            $asal = url()->previous();
            if ($this->halamanAsalValid($asal, $request)) {
                $request->session()->put('lupa_kembali', $asal);
            }
        }

        return view('auth.lupa-password', [
            'kembaliUrl' => $user ? $request->session()->get('lupa_kembali', route('dashboard')) : route('login'),
            'emailAwal' => $user?->email,
        ]);
    }

    /** Hanya halaman di aplikasi ini, dan bukan halaman lupa/reset password itu sendiri. */
    private function halamanAsalValid(string $url, Request $request): bool
    {
        $bagian = parse_url($url);
        if (($bagian['host'] ?? null) !== $request->getHost()) {
            return false;
        }

        return ! Str::startsWith(ltrim($bagian['path'] ?? '', '/'), ['lupa-password', 'reset-password']);
    }

    /** Jawabannya selalu sama, supaya orang luar tidak bisa menebak email mana yang terdaftar. */
    public function store(Request $request): RedirectResponse
    {
        $pesan = 'Masukkan alamat email yang valid.';
        $data = $request->validate(['email' => 'required|string|email'], [
            'email.required' => $pesan,
            'email.string' => $pesan,
            'email.email' => $pesan,
        ]);

        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            // Mailer log menulis link beserta token ke laravel.log, jadi token tidak boleh dibuat.
            Log::warning('Lupa password: mailer belum dikonfigurasi, link reset tidak dikirim.');
        } else {
            $email = Str::lower($data['email']);

            // Dijalankan setelah respons terkirim: waktu respons tidak membedakan email terdaftar.
            defer(function () use ($email) {
                try {
                    Password::sendResetLink([
                        'email' => fn ($query) => $query->whereRaw('lower(email) = ?', [$email]),
                    ]);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        return back()->with('status', 'Jika email terdaftar, link reset sudah dikirim.');
    }
}
