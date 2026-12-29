<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class ShotValidationException extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
