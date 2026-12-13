<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One-time 6-digit code for the mobile forgot-password flow (BUG-041). Queued: SMTP time and errors must not show in the API response. */
class PasswordResetCode extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode Reset Password VBAT')
            ->line('Gunakan kode berikut untuk membuat password baru di aplikasi VBAT:')
            ->line("**{$this->code}**")
            ->line('Kode berlaku 15 menit dan hanya bisa dipakai satu kali.')
            ->line('Abaikan email ini jika Anda tidak meminta reset password.');
    }
}
