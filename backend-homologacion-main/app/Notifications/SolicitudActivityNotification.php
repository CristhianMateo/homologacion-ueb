<?php

namespace App\Notifications;

use App\Services\DemonstrationSignatureService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class SolicitudActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public function __construct(public int $solicitudId, public string $event, public string $message, public ?string $frontendPath = null, public bool $forceMail = false)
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
        return $this->mailAllowed($notifiable) ? ['database', 'mail'] : ['database'];
    }

    /** @return array<string, string> */
    public function viaConnections(): array
    {
        return ['database' => 'sync', 'mail' => config('queue.default')];
    }

    /** @return array<string, string> */
    public function viaQueues(): array
    {
        return ['mail' => 'notifications'];
    }

    private function mailAllowed(object $notifiable): bool
    {
        if (! ($this->forceMail ? config('notifications.workflow_mail_enabled') : config('notifications.student_mail_enabled'))) {
            return false;
        }
        if (app(DemonstrationSignatureService::class)->caseHasDemo($this->solicitudId)) {
            return in_array(strtolower($notifiable->email), config('notifications.demo_mail_recipients', []), true);
        }

        return true;
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! $notifiable->cuenta_activa) {
            return false;
        }
        if ($channel === 'database') {
            return ! $notifiable->notifications()->whereKey($this->id)->exists();
        }

        return $this->mailAllowed($notifiable) && ! DB::table('notification_delivery_logs')
            ->where('notification_id', $this->id)->where('channel', 'mail')
            ->whereIn('status', ['aceptado_por_transporte', 'simulado'])->exists();
    }

    private function displayMessage(): string
    {
        if (app(DemonstrationSignatureService::class)->caseHasDemo($this->solicitudId)) {
            return '[PRUEBA: sin validez oficial] '.str_replace(['firmados', 'firmado', 'firmada'], ['autorizados para prueba', 'autorizado para prueba', 'autorizada para prueba'], $this->message);
        }

        return $this->message;
    }

    public function failed(\Throwable $exception): void
    {
        DB::table('notification_delivery_logs')->updateOrInsert(
            ['notification_id' => $this->id, 'channel' => 'mail'],
            ['notification_type' => self::class, 'status' => 'fallido', 'error_class' => $exception::class, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/#/'.($this->frontendPath ?? 'solicitudes/'.$this->solicitudId);

        return (new MailMessage)
            ->subject((app(DemonstrationSignatureService::class)->caseHasDemo($this->solicitudId) ? '[PRUEBA] ' : '').'Actualización de tu solicitud #'.$this->solicitudId.' · UEB')
            ->markdown('mail.solicitud-activity', [
                'nombre' => $notifiable->nombres_completos,
                'solicitudId' => $this->solicitudId,
                'mensaje' => $this->displayMessage(),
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
            'mensaje' => $this->displayMessage(),
            'url' => $this->frontendPath ?? 'solicitudes/'.$this->solicitudId,
        ];
    }
}
