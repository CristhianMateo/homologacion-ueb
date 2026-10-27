<?php

namespace Tests;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

trait CreatesInstitutionalTemplates
{
    protected function docxTemplate(string $type = 'informe'): UploadedFile
    {
        $word = new PhpWord;
        $section = $word->addSection();
        $section->addText('UEB - FORMATO DE PRUEBA AUTOMATIZADA');
        foreach (['estudiante', 'cedula', 'carrera', 'numero', 'antecedentes', 'fundamentos', 'disposiciones', 'conclusiones', 'resultado_oficial'] as $field) {
            $section->addText('${'.$field.'}');
        }
        if ($type === 'comparativa') {
            $table = $section->addTable();
            $table->addRow();
            foreach (['fila', 'origen', 'destino', 'creditos_origen', 'creditos_destino', 'coincidencia', 'ciclo'] as $field) {
                $table->addCell()->addText('${'.$field.'}');
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'ueb-template-test-');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($path);

            return UploadedFile::fake()->createWithContent('plantilla.docx', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
