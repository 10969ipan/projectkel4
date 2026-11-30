<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StoreVerifyEmailNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $verifyUrl)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifikasi Email Akun - Pharmacare')
            ->greeting("Selamat datang, {$notifiable->name}!")
            ->line('Terima kasih telah mendaftar di Pharmacare. Silakan klik tombol di bawah ini untuk memverifikasi alamat email Anda.')
            ->action('Verifikasi Email Sekarang', $this->verifyUrl)
            ->line('Tautan verifikasi ini berlaku selama 60 menit.')
            ->line('Jika Anda tidak merasa membuat akun ini, abaikan email ini.');
    }
}
