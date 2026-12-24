<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;
use Throwable;

class AiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $providerMessage = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
