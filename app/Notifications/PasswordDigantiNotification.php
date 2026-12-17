<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pemberitahuan ke pemilik akun setelah password diganti lewat link reset. */
class PasswordDigantiNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Password Anda telah diganti')
            ->view('emails.password-diganti', ['nama' => $notifiable->name]);
    }
}
