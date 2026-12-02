<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Business rule violation with a stable error key (e.g. "voucher.not_found") and a Polish message
 * for UIs. API responses return {error: key, message}.
 */
class DomainException extends RuntimeException
{
    public function __construct(public readonly string $key, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function make(string $key, string $message, int $status = 422): self
    {
        return new self($key, $message, $status);
    }
}
