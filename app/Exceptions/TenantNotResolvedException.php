<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando se intenta consultar datos de un tenant
 * sin que exista contexto de tenant (fail-closed).
 * Se renderiza como HTTP 400 en bootstrap/app.php.
 */
class TenantNotResolvedException extends RuntimeException
{
    public function __construct(
        string $message = 'No se pudo identificar el negocio (tenant). Envía el header X-Tenant o un token válido.'
    ) {
        parent::__construct($message);
    }
}
