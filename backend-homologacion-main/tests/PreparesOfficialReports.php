<?php

namespace Tests;

use App\Models\Facultad;
use App\Models\Solicitud;
use App\Services\OfficePdfConverter;
use Illuminate\Testing\TestResponse;

trait PreparesOfficialReports
{
    protected function publishOfficialReportViaHttp(int $requestId, string $number = 'OFICIO-PRUEBA'): TestResponse
    {
        $record = Solicitud::findOrFail($requestId);
        if (! $record->carrera_origen) {
            $record->update(['carrera_origen' => 'Carrera de origen de prueba']);
        }
        if (! $record->carrera->facultad_id) {
            $faculty = Facultad::firstOrCreate(['nombre' => 'Facultad de Ciencias Administrativas, Gestión Empresarial e Informática'], ['activa' => true]);
            $record->carrera->update(['facultad_id' => $faculty->id]);
        }
        $converter = \Mockery::mock(OfficePdfConverter::class);
        $converter->shouldReceive('convert')->andReturn("%PDF-1.4\nDocumento de prueba");
        $this->app->instance(OfficePdfConverter::class, $converter);
        $url = '/api/v1/coordinator/solicitudes/'.$requestId.'/technical-report';
        $schema = $this->getJson($url.'/preparation')->assertOk()->assertJsonPath('data.disponible', true)->json('data');
        $data = $schema['datos'];
        foreach ($schema['campos'] as $field) {
            $data[$field['key']] = match ($field['type']) {
                'communication_type' => 'oficio', 'student_title' => 'señorita', 'date' => '2026-11-02', 'number' => 8, default => 'Referencia de prueba',
            };
        }
        $data['numero_oficio'] = $number;
        if (array_key_exists('modalidad', $data)) {
            $data['modalidad'] = 'Presencial';
        }
        foreach ($schema['comparaciones'] as $comparison) {
            $registered = $data['calificaciones'][$comparison['id']] ?? [];
            $origin = $registered['origen'] !== '' ? $registered['origen'] : 8;
            $target = $registered['destino'] !== '' ? $registered['destino'] : $origin;
            $data['calificaciones'][$comparison['id']] = ['origen' => $origin, 'destino' => $target, 'estado_origen' => 'Aprobado'];
        }
        $preview = $this->postJson($url.'/preview', ['datos' => $data, 'revision' => $schema['revision'], 'version_base' => $schema['version_base']])->assertOk()->json('data');

        return $this->postJson($url, ['vista_previa' => $preview['vista_previa'], 'confirmar' => true]);
    }
}
