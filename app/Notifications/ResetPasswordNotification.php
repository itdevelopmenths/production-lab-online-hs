<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Email link reset berbahasa Indonesia. URL-nya diatur `ResetPassword::createUrlUsing` di AppServiceProvider. */
class ResetPasswordNotification extends ResetPassword
{
    protected function buildMailMessage($url)
    {
        return (new MailMessage)
            ->subject('Reset password Supply Chain Heaven Scent')
            ->view('emails.reset-password', [
                'url' => $url,
                'menit' => config('auth.passwords.users.expire'),
            ]);
    }
}
