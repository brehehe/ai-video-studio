<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class PlannerException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $detail = '')
    {
        parent::__construct($errorCode.($detail !== '' ? ': '.$detail : ''));
    }
}
