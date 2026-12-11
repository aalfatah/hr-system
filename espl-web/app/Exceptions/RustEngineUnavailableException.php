<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class RustEngineUnavailableException extends RuntimeException
{
    public function __construct(
        string $message = 'Layanan kalkulasi lembur (espl-engine) sedang tidak aktif atau tidak dapat dijangkau.',
        int $code = 503,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
