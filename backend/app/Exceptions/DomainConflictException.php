<?php

namespace App\Exceptions;

use RuntimeException;

class DomainConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly array $errors = [],
        public readonly int $statusCode = 409,
    ) {
        parent::__construct($message, $statusCode);
    }
}
