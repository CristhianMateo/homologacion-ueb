<?php

namespace App\Providers;

use App\Contracts\SignedPdfVerifier;
use App\Models\HistorialEstadoSolicitud;
use App\Models\ObservacionDocumentacion;
use App\Models\ResolucionSolicitud;
use App\Notifications\SolicitudActivityNotification;
use App\Observers\StudentActivityObserver;
use App\Services\PyHankoSignedPdfVerifier;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SignedPdfVerifier::class, PyHankoSignedPdfVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(NotificationSent::class, function ($event): void {
            if ($event->channel === 'database' && $event->notification instanceof SolicitudActivityNotification && in_array('mail', $event->notification->via($event->notifiable), true)) {
                DB::table('notification_delivery_logs')->insertOrIgnore([
                    'notification_id' => $event->notification->id, 'channel' => 'mail',
                    'user_id' => $event->notifiable->id, 'notification_type' => $event->notification::class,
                    'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($event->channel !== 'mail') {
                return;
            }
            $transport = config('mail.mailers.'.config('mail.default').'.transport');
            DB::table('notification_delivery_logs')->updateOrInsert(
                ['notification_id' => $event->notification->id, 'channel' => 'mail'],
                ['user_id' => $event->notifiable->id, 'notification_type' => $event->notification::class, 'status' => in_array($transport, ['array', 'log'], true) ? 'simulado' : 'aceptado_por_transporte', 'error_class' => null, 'created_at' => now(), 'updated_at' => now()],
            );
        });
        HistorialEstadoSolicitud::observe(StudentActivityObserver::class);
        ObservacionDocumentacion::observe(StudentActivityObserver::class);
        ResolucionSolicitud::observe(StudentActivityObserver::class);
    }
}
