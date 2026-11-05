<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountActivationNotification extends Notification
{
    /**
     * Create a new notification instance.
     */
    public function __construct(public string $token, public bool $firstAccess = true) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('app.frontend_url'), '/').'/restablecer-contrasena?'.http_build_query([
            'token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)->subject('Configura tu cuenta — Homologación y Reconocimiento UEB')
            ->greeting('Hola, '.$notifiable->nombres_completos)
            ->line('Se ha creado tu cuenta en el Sistema de Homologación y Reconocimiento de la UEB.')
            ->line('Establece tu contraseña personal antes de ingresar. Tu identificación no es una contraseña.')
            ->action('Establecer mi contraseña', $url)
            ->line($this->firstAccess ? 'Este enlace es de un solo uso y no tiene fecha de caducidad.' : 'Este enlace es de un solo uso y caduca en '.config('auth.passwords.users.expire').' minutos.')
            ->view('mail.account-activation', ['nombre' => $notifiable->nombres_completos, 'email' => $notifiable->email, 'url' => $url, 'firstAccess' => $this->firstAccess, 'minutos' => config('auth.passwords.users.expire')]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
