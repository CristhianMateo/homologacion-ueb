<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SolicitudActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $solicitudId, public string $event, public string $message)
    {
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return config('notifications.student_mail_enabled')
            ? ['database', 'mail']
            : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/#/solicitudes/'.$this->solicitudId;

        return (new MailMessage)
            ->subject('Actualización de tu solicitud #'.$this->solicitudId.' · UEB')
            ->markdown('mail.solicitud-activity', [
                'nombre' => $notifiable->nombres_completos,
                'solicitudId' => $this->solicitudId,
                'mensaje' => $this->message,
                'url' => $url,
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'solicitud_id' => $this->solicitudId,
            'evento' => $this->event,
            'mensaje' => $this->message,
            'url' => route('student.solicitudes.show', $this->solicitudId, false),
        ];
    }
}
