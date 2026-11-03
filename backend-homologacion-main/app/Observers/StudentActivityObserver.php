<?php

namespace App\Observers;

use App\Models\HistorialEstadoSolicitud;
use App\Models\ObservacionDocumentacion;
use App\Models\ResolucionSolicitud;
use App\Notifications\SolicitudActivityNotification;
use App\Services\DemonstrationSignatureService;

class StudentActivityObserver
{
    public function created(HistorialEstadoSolicitud|ObservacionDocumentacion|ResolucionSolicitud $record): void
    {
        if ($record instanceof ObservacionDocumentacion) {
            $solicitud = $record->solicitudDocumento->solicitud;
            $event = 'documento_observado';
            $document = $record->solicitudDocumento;
            $message = 'Debes corregir el documento '.($document->requisito_nombre ?? $document->documentoRequerido?->nombre_documento ?? 'del expediente').'. Motivo: '.$record->observacion;
        } elseif ($record instanceof HistorialEstadoSolicitud) {
            $solicitud = $record->solicitud;
            $event = 'estado_actualizado';
            $message = match ($record->estadoSolicitud->nombre) {
                'decanato_informe_pendiente_firma' => 'El informe técnico está preparado y pendiente de firma electrónica.',
                'decanato_informe_enviado' => 'El Coordinador remitió el informe firmado a Secretaría del Decanato.',
                'decanato_informe_recibido' => 'Secretaría del Decanato confirmó la recepción de tu informe.',
                'decanato_resolucion_enviada' => 'La resolución está en revisión del Decano.',
                'decanato_documentos_remitidos' => 'Secretaría remitió los documentos finales al Coordinador. Están pendientes de recepción.',
                'decanato_resolucion_firmada' => 'La resolución fue firmada. Secretaría preparará su remisión al Coordinador.',
                'decanato_resolucion_borrador' => 'Secretaría está elaborando la resolución del trámite.',
                'decanato_resolucion_devuelta' => 'El Decano solicitó correcciones del documento administrativo.',
                'en_recepcion' => 'Secretaría registró tu solicitud y está recibiendo la documentación.',
                'pendiente_entrega' => 'La evaluación académica finalizó. Secretaría gestionará la entrega del resultado correspondiente.',
                'cerrado' => 'Secretaría registró la entrega del resultado y el cierre administrativo de tu trámite.',
                'pendiente' => 'Tu solicitud está pendiente de revisión.',
                'en_revision' => 'El coordinador está revisando tu documentación.',
                'observado' => 'Tu documentación tiene observaciones. Revisa el checklist para saber qué corregir.',
                'en_proceso' => 'Tu documentación fue validada. La solicitud pasó al análisis académico.',
                'revisado' => 'El análisis académico de tu solicitud fue revisado.',
                'aprobado' => $solicitud->circuito_electronico ? 'Se registró una evaluación académica. El resultado oficial del Consejo todavía debe registrarse.' : 'Tu solicitud fue aprobada en la etapa académica.',
                'en_consejo' => 'Tu solicitud pasó a revisión del Consejo.',
                'listo' => 'Tu proceso finalizó. Ya puedes consultar y descargar la resolución.',
                'terminado' => 'Tu proceso académico ha terminado.',
                'rechazado' => 'Tu solicitud fue rechazada. Consulta el expediente para conocer el motivo.',
                default => 'Hay una actualización en el estado de tu solicitud.',
            };
        } else {
            $solicitud = $record->solicitud;
            $event = 'resolucion_registrada';
            $message = 'Se registró una resolución. Podrá descargarla cuando la solicitud esté lista.';
        }

        $officialCompletion = $record instanceof HistorialEstadoSolicitud
            && $record->estadoSolicitud->nombre === 'terminado'
            && $solicitud->circuito_electronico
            && ! app(DemonstrationSignatureService::class)->caseHasDemo($solicitud->id);
        $draft = $record instanceof HistorialEstadoSolicitud && $record->estadoSolicitud->nombre === 'decanato_resolucion_borrador';
        if (! $officialCompletion && ! $draft) {
            $solicitud->estudiante->notify(new SolicitudActivityNotification($solicitud->id, $event, $message, null, (bool) $solicitud->circuito_electronico));
        }
        if ($record instanceof HistorialEstadoSolicitud && $record->usuario_responsable_id && $record->estadoSolicitud->nombre === 'en_revision' && $solicitud->coordinador_id !== $record->usuario_responsable_id) {
            $solicitud->coordinador?->notify(new SolicitudActivityNotification($solicitud->id, 'expediente_recibido', 'Tienes un expediente pendiente de revisión documental.', 'solicitudes/'.$solicitud->id, true));
        }
    }
}
