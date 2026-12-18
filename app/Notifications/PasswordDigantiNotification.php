<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pemberitahuan ke pemilik akun setelah password diganti. `$cara` masuk ke kalimat email. */
class PasswordDigantiNotification extends Notification
{
    public function __construct(public readonly string $cara = 'lewat link reset') {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Password Anda telah diganti — Supply Chain Heaven Scent')
            ->view('emails.password-diganti', ['nama' => $notifiable->name, 'cara' => $this->cara]);
    }
}
