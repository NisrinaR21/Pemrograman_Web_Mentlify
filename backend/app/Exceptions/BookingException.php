<?php

namespace App\Exceptions;

use RuntimeException;

/** Kesalahan aturan bisnis booking, langsung diterjemahkan jadi respons JSON. */
class BookingException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }
}
