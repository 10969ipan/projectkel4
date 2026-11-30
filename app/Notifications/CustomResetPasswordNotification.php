<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $resetUrl,
        private readonly string $appLabel = 'SIMA-APOTEK'
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Reset Password - {$this->appLabel}")
            ->greeting("Halo, {$notifiable->name}!")
            ->line("Kami menerima permintaan untuk mereset password akun {$this->appLabel} Anda.")
            ->action('Reset Password Sekarang', $this->resetUrl)
            ->line('Tautan ini berlaku selama 60 menit.')
            ->line('Jika Anda tidak merasa meminta reset password, abaikan email ini.');
    }
}
