<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

class OtpDeliveryException extends ValidationException
{
    public string $reference;

    public string $purpose;

    public string $domain;

    public string $reason;

    public static function failed(string $message, string $reference, string $purpose, string $domain, string $reason): self
    {
        $exception = self::withMessages(['email' => $message]);
        $exception->reference = $reference;
        $exception->purpose = $purpose;
        $exception->domain = $domain;
        $exception->reason = $reason;

        return $exception;
    }
}
