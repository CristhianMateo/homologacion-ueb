<?php

return [
    // Laravel consulta esta configuración al recibir cada petición.
    // En Dokploy, el contenedor HTTP solo debe ser accesible a través de Traefik.
    'proxies' => env('TRUSTED_PROXIES'),
];
