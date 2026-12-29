<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class TtsException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $waitingState = 'failed',
    ) {
        parent::__construct($errorCode);
    }
}
