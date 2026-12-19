<?php

namespace App\Services;

use RuntimeException;

class SendboxException extends RuntimeException
{
    public function __construct(string $message, private int $httpStatus = 0, public array $payload = [], private ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    // 4xx means the submitted route/weight is invalid (shopper's address
    // problem); connection errors and 5xx stay pending for retry/fallback.
    public function isRejection(): bool
    {
        return $this->httpStatus >= 400 && $this->httpStatus < 500;
    }
}
