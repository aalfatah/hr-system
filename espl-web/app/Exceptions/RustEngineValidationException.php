<?php

namespace App\Exceptions;

use RuntimeException;

class RustEngineValidationException extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $errors
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'VALIDATION_ERROR',
        public readonly array $errors = [],
        public readonly array $payload = [],
        public readonly bool $uiErrorPopup = true
    ) {
        parent::__construct($message, 422);
    }
}
