<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class CastingException extends RuntimeException
{
    /** @param array<int,string> $missingRoles */
    public function __construct(public readonly string $errorCode, public readonly array $missingRoles = [])
    {
        parent::__construct($errorCode);
    }
}
