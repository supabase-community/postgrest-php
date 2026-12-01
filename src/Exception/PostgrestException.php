<?php

declare(strict_types=1);

namespace Supabase\Postgrest\Exception;

class PostgrestException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $responseBody = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $details = null,
        public readonly ?string $hint = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }
}
