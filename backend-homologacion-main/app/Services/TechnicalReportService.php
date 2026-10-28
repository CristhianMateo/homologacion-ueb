<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class TechnicalReportService
{
    public function __construct(private CoordinatorAccessService $access, private SolicitudWorkflowService $workflow, private AcademicReportPdf $renderer) {}

    public function generate(User $coordinator, Solicitud $solicitud, ?string $reportNumber = null): string
    {
        $newPath = null;
        try {
            return DB::transaction(function () use ($coordinator, $solicitud, $reportNumber, &$newPath): string {
                $locked = $this->access->solicitud($coordinator, $solicitud->id, true);
                $locked->load([
                    'estudiante.antecedentesAcademicos', 'carrera.facultad', 'tramiteProceso.tipoTramite', 'tramiteProceso.tipoProceso',
                    'comparacionesAsignaturas.asignaturaOrigen', 'comparacionesAsignaturas.asignaturasOrigen', 'comparacionesAsignaturas.asignaturaDestino', 'resultado.coordinador',
                    'resultado.mallaOrigen', 'resultado.mallaDestino.asignaturas',
                ]);
                abort_unless($locked->resultado !== null, 409, 'La solicitud todavía no tiene resultado académico.');
                $existingPath = $locked->resultado->ruta_informe_tecnico;
                if ($existingPath && Storage::disk('local')->exists($existingPath)) {
                    if ($locked->circuito_electronico) {
                        app(DecanatoWorkflowService::class)->begin($coordinator, $locked);
                    } elseif ($locked->documentacion_versionada && $locked->isRecognition()) {
                        app(AcademicDocumentService::class)->prepareLegacyDraft($coordinator, $locked);
                    } elseif (in_array($this->workflow->currentState($locked), ['revisado', 'aprobado'], true)) {
                        $this->workflow->transition($locked, $locked->secretaria_id ? 'pendiente_entrega' : 'terminado', $coordinator, $locked->secretaria_id ? 'Informe académico generado. Pendiente de entrega y cierre por Secretaría.' : 'Informe académico generado. Proceso terminado automáticamente.');
                    }

                    return $existingPath;
                }
                abort_unless(in_array($this->workflow->currentState($locked), ['revisado', 'aprobado'], true), 409, 'Complete el análisis académico antes de generar el informe.');

                $path = $newPath = 'informes-tecnicos/solicitud-'.$locked->id.'-'.bin2hex(random_bytes(8)).'.pdf';
                $texts = $reportNumber !== null ? ['numero' => trim($reportNumber)] : [];
                $referenceFormat = $reportNumber !== null ? ($locked->isRecognition() ? 'reconocimiento_referencia' : 'homologacion_referencia') : null;
                $bytes = match ($referenceFormat) {
                    'reconocimiento_referencia' => app(RecognitionReportPdf::class)->render($locked, trim($reportNumber)),
                    'homologacion_referencia' => app(HomologationReportPdf::class)->render($locked, trim($reportNumber)),
                    default => $this->renderer->render($locked, $texts),
                };
                $stored = Storage::disk('local')->put($path, $bytes);
                if (! $stored) {
                    throw new RuntimeException('No fue posible almacenar el informe técnico.');
                }
                $locked->resultado->update([
                    'ruta_informe_tecnico' => $path,
                    'informe_generado_at' => now(),
                ]);
                if ($locked->circuito_electronico) {
                    app(DecanatoWorkflowService::class)->begin($coordinator, $locked);
                } elseif ($locked->documentacion_versionada && $locked->isRecognition()) {
                    app(AcademicDocumentService::class)->prepareLegacyDraft($coordinator, $locked);
                } elseif (in_array($this->workflow->currentState($locked), ['revisado', 'aprobado'], true)) {
                    $this->workflow->transition($locked, $locked->secretaria_id ? 'pendiente_entrega' : 'terminado', $coordinator, $locked->secretaria_id ? 'Informe académico generado. Pendiente de entrega y cierre por Secretaría.' : 'Informe académico generado. Proceso terminado automáticamente.');
                }

                if ($texts !== []) {
                    $document = $locked->documentosGenerados()->where('tipo', 'informe')->orderByDesc('version')->first();
                    if ($document) {
                        $document->update(['contenido' => [...($document->contenido ?? []), ...$texts, ...($referenceFormat ? ['formato' => $referenceFormat] : [])]]);
                    }
                }

                return $path;
            });
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }
    }
}
