<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class BudgetException extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
