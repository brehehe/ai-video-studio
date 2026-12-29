<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class ElevenLabsException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $httpStatus = 0,
        public readonly bool $confirmedReject = false,
        public readonly bool $ambiguous = false,
        public readonly ?int $retryAfter = null,
        public readonly ?string $category = null,
    ) {
        parent::__construct($errorCode);
    }
}
