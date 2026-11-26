<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando una salida ya no tiene cupos suficientes.
 *
 * Al lanzarse dentro de DB::transaction, Laravel revierte toda la
 * operación y el controlador responde con HTTP 422.
 */
class CuposInsuficientesException extends RuntimeException
{
    public static function paraSalida(int $salidaId): self
    {
        return new self(
            "La salida {$salidaId} no tiene cupos suficientes para la cantidad solicitada."
        );
    }
}
