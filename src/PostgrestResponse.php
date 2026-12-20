<?php

declare(strict_types=1);

namespace Supabase\Postgrest;

use Psr\Http\Message\ResponseInterface;

final readonly class PostgrestResponse
{
    public function __construct(
        public mixed $data,
        public int $status,
        public ?int $count,
        public ResponseInterface $rawResponse,
    ) {}
}
