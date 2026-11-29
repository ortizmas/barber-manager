<?php

namespace App\Exceptions;

use RuntimeException;

class TenantNotResolvedException extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self("Cannot persist [{$model}] without an active tenant context.");
    }
}
