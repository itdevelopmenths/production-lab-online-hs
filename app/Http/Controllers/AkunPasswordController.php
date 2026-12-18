<?php

namespace App\Http\Controllers;

use App\Notifications\PasswordDigantiNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

// Bukan defer() global: ekstensi Swoole, bila terpasang, punya fungsi bernama sama yang menimpa helper Laravel.
use function Illuminate\Support\defer;

class AkunPasswordController extends Controller
{
    public function edit(): View
    {
        return view('akun.password');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(8)->uncompromised()],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
            'current_password.string' => 'Password lama salah.',
            'current_password.current_password' => 'Password lama salah.',
            'password.required' => 'Password baru wajib diisi.',
            'password.string' => 'Password baru tidak valid.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.different' => 'Password baru harus berbeda dari password lama.',
            'password.uncompromised' => 'Password ini pernah bocor. Gunakan password lain.',
        ]);

        $user = $request->user();

        // Cast `hashed` di model yang meng-hash password.
        $user->forceFill(['password' => $request->input('password')]);
        $user->setRememberToken(Str::random(60));
        $user->save();

        // Sesi saat ini tetap login dan sesinya diganti id-nya. Token "ingat saya" sudah diganti, jadi bila
        // perangkat ini memakainya, cookie barunya dikirim; perangkat lain kehilangan cookie lamanya.
        $guard = Auth::guard();
        $guard->login($user, $request->cookies->has($guard->getRecallerName()));

        // Sesi di perangkat lain keluar (hanya untuk driver `database`).
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        Log::info('Password diganti', ['user_id' => $user->id, 'ip' => $request->ip()]);

        defer(function () use ($user) {
            try {
                $user->notify(new PasswordDigantiNotification('lewat halaman ganti password'));
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return redirect()->route('akun.password.edit')->with('success', 'Password berhasil diganti.');
    }
}
