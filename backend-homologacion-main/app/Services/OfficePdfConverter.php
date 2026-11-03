<?php

namespace App\Services;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class OfficePdfConverter
{
    public function convert(string $document, string $directory): string
    {
        $binary = config('official_reports.office_binary');
        abort_unless(is_file($binary) && is_executable($binary), 503, 'El conversor Word a PDF no está disponible. Configure LibreOffice antes de generar el informe.');
        $profile = str_replace('\\', '/', $directory.'/office-profile');
        $profileUri = 'file://'.(str_starts_with($profile, '/') ? '' : '/').implode('/', array_map('rawurlencode', explode('/', $profile)));
        $profileUri = str_replace('%3A', ':', $profileUri);
        $process = new Process([$binary, '-env:UserInstallation='.$profileUri, '--headless', '--nologo', '--nodefault', '--nofirststartwizard', '--convert-to', 'pdf:writer_pdf_Export', '--outdir', $directory, $document]);
        $timeout = (int) config('official_reports.conversion_timeout');
        $previousLimit = (int) ini_get('max_execution_time');
        if ($previousLimit > 0) {
            set_time_limit(max($previousLimit, $timeout + 15));
        }
        $process->setTimeout($timeout);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            abort(503, 'La conversión del Word excedió el tiempo disponible. El borrador se conserva; reintente la vista previa.');
        } finally {
            if ($previousLimit > 0) {
                set_time_limit($previousLimit);
            }
        }
        $pdf = $directory.'/'.pathinfo($document, PATHINFO_FILENAME).'.pdf';
        abort_unless($process->isSuccessful() && is_file($pdf), 503, 'No se pudo convertir el Word institucional a PDF. El borrador se conserva; reintente la generación.');
        $bytes = file_get_contents($pdf);
        abort_unless(str_starts_with($bytes, '%PDF-'), 503, 'El conversor no produjo un PDF válido.');

        return $bytes;
    }
}
