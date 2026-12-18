<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordDigantiNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as AturanPassword;

// Bukan defer() global: ekstensi Swoole, bila terpasang, punya fungsi bernama sama yang menimpa helper Laravel.
use function Illuminate\Support\defer;

class ResetPasswordController extends Controller
{
    /** Satu pesan untuk token salah, token kedaluwarsa, dan email tidak dikenal. */
    private const TIDAK_VALID = 'Link tidak valid atau kedaluwarsa.';

    public function create(Request $request, string $token): Response
    {
        $email = $request->query('email');

        // Token ada di URL: jangan sampai tersimpan di cache atau ikut terkirim sebagai Referer.
        return response()
            ->view('auth.reset-password', ['token' => $token, 'email' => is_string($email) ? $email : ''])
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|string|email',
            'password' => ['required', 'string', 'confirmed', AturanPassword::min(8)->uncompromised()],
        ], [
            'token.required' => self::TIDAK_VALID,
            'token.string' => self::TIDAK_VALID,
            'email.required' => self::TIDAK_VALID,
            'email.string' => self::TIDAK_VALID,
            'email.email' => self::TIDAK_VALID,
            'password.required' => 'Password baru wajib diisi.',
            'password.string' => 'Password baru tidak valid.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.uncompromised' => 'Password ini pernah bocor. Gunakan password lain.',
        ]);

        $status = Password::reset(
            $data + ['password_confirmation' => $request->input('password_confirmation')],
            fn (User $user, string $password) => $this->gantiPassword($user, $password, $request->ip()),
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => self::TIDAK_VALID])->withInput($request->only('email'));
        }

        // Bila link dibuka di browser yang masih login, perangkat ini ikut keluar seperti perangkat lain.
        if (Auth::check()) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->with('status', 'Password berhasil diganti. Silakan login dengan password baru.');
    }

    private function gantiPassword(User $user, string $password, ?string $ip): void
    {
        // Cast `hashed` di model yang meng-hash password.
        $user->forceFill(['password' => $password]);
        $user->setRememberToken(Str::random(60));
        $user->save();

        // Semua sesi yang masih login ikut keluar.
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

        event(new PasswordReset($user));
        Log::info('Password direset', ['user_id' => $user->id, 'ip' => $ip]);

        defer(function () use ($user) {
            try {
                $user->notify(new PasswordDigantiNotification);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
