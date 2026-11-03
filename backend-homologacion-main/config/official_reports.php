<?php

return [
    'office_binary' => env('OFFICE_PDF_BINARY', PHP_OS_FAMILY === 'Windows' ? 'C:/Program Files/LibreOffice/program/soffice.com' : '/usr/bin/libreoffice'),
    'conversion_timeout' => 90,
];
