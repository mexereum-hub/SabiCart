<?php

namespace App\Services;

use RuntimeException;

class KorapayException extends RuntimeException
{
    public function __construct(string $message, private int $httpStatus = 0, public array $payload = [])
    {
        parent::__construct($message);
    }

    // 4xx responses (and soft rejections with status=false) mean the submitted
    // details failed the check; auth/rate-limit/network errors and 5xx stay
    // pending for review.
    public function isRejection(): bool
    {
        return $this->httpStatus >= 400 && $this->httpStatus < 500
            && ! in_array($this->httpStatus, [401, 403, 408, 429], true);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
