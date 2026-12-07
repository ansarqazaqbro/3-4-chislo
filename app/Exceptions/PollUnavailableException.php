<?php

namespace App\Exceptions;

use Carbon\Carbon;
use RuntimeException;

class PollUnavailableException extends RuntimeException
{
    public function __construct(
        public readonly int $statusCode,
        public readonly string $title,
        public readonly string $userMessage,
        public readonly ?Carbon $startsAt = null,
    ) {
        parent::__construct($userMessage, $statusCode);
    }
}
