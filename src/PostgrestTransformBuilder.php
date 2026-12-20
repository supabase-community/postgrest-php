<?php

declare(strict_types=1);

namespace Supabase\Postgrest;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Supabase\Postgrest\Exception\PostgrestException;

class PostgrestTransformBuilder
{
    protected string $url;

    protected string $method;

    /** @var array<string, string> */
    protected array $headers;

    protected string $schema;

    /** @var list<array{string, string}> */
    protected array $queryParams;

    protected mixed $body;

    protected bool $isMaybeSingle = false;

    protected bool $isCsv = false;

    protected bool $isExplain = false;

    protected ClientInterface $httpClient;

    protected RequestFactoryInterface $requestFactory;

    protected StreamFactoryInterface $streamFactory;

    /**
     * @param  array<string, string>  $headers
     * @param  list<array{string, string}>  $queryParams
     */
    public function __construct(
        string $url,
        string $method,
        array $headers,
        string $schema,
        mixed $body,
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        array $queryParams = [],
    ) {
        $this->url = $url;
        $this->method = $method;
        $this->headers = $headers;
        $this->schema = $schema;
        $this->body = $body;
        $this->httpClient = $httpClient;
        $this->requestFactory = $requestFactory;
        $this->streamFactory = $streamFactory;
        $this->queryParams = $queryParams;
    }

    public function select(string $columns = '*'): static
    {
        $this->setQueryParam('select', self::cleanColumns($columns));
        $this->appendPrefer('return=representation');

        return $this;
    }

    public function order(
        string $column,
        bool $ascending = true,
        bool $nullsFirst = false,
        ?string $referencedTable = null,
    ): static {
        $key = $referencedTable !== null ? "{$referencedTable}.order" : 'order';
        $value = "{$column}.".($ascending ? 'asc' : 'desc').'.'.($nullsFirst ? 'nullsfirst' : 'nullslast');

        $updated = [];
        $found = false;

        foreach ($this->queryParams as [$existingKey, $existingValue]) {
            if (! $found && $existingKey === $key) {
                $updated[] = [$key, "{$existingValue},{$value}"];
                $found = true;
            } else {
                $updated[] = [$existingKey, $existingValue];
            }
        }

        if ($found) {
            $this->queryParams = $updated;

            return $this;
        }

        $this->appendQueryParam($key, $value);

        return $this;
    }

    public function limit(int $count, ?string $referencedTable = null): static
    {
        $key = $referencedTable !== null ? "{$referencedTable}.limit" : 'limit';
        $this->setQueryParam($key, (string) $count);

        return $this;
    }

    public function range(int $from, int $to, ?string $referencedTable = null): static
    {
        $offsetKey = $referencedTable !== null ? "{$referencedTable}.offset" : 'offset';
        $limitKey = $referencedTable !== null ? "{$referencedTable}.limit" : 'limit';

        $this->setQueryParam($offsetKey, (string) $from);
        $this->setQueryParam($limitKey, (string) ($to - $from + 1));

        return $this;
    }

    public function single(): static
    {
        $this->setHeader('Accept', 'application/vnd.pgrst.object+json');

        return $this;
    }

    public function maybeSingle(): static
    {
        $this->setHeader('Accept', 'application/vnd.pgrst.object+json');
        $this->isMaybeSingle = true;

        return $this;
    }

    public function csv(): static
    {
        $this->setHeader('Accept', 'text/csv');
        $this->isCsv = true;

        return $this;
    }

    public function geojson(): static
    {
        $this->setHeader('Accept', 'application/geo+json');

        return $this;
    }

    public function explain(
        bool $analyze = false,
        bool $verbose = false,
        bool $settings = false,
        bool $buffers = false,
        bool $wal = false,
        string $format = 'text',
    ): static {
        $options = [];

        if ($analyze) {
            $options[] = 'analyze';
        }

        if ($verbose) {
            $options[] = 'verbose';
        }

        if ($settings) {
            $options[] = 'settings';
        }

        if ($buffers) {
            $options[] = 'buffers';
        }

        if ($wal) {
            $options[] = 'wal';
        }

        $this->setHeader(
            'Accept',
            sprintf(
                'application/vnd.pgrst.plan+%s; for="application/json"; options=%s',
                $format,
                implode('|', $options),
            ),
        );
        $this->isExplain = true;

        return $this;
    }

    public function withHeader(string $name, string $value): static
    {
        $this->setHeader($name, $value);

        return $this;
    }

    public function execute(): PostgrestResponse
    {
        if ($this->schema !== 'public') {
            $profileHeader = in_array($this->method, ['GET', 'HEAD'], true)
                ? 'Accept-Profile'
                : 'Content-Profile';

            $this->setHeader($profileHeader, $this->schema);
        }

        $request = $this->requestFactory->createRequest($this->method, $this->buildUrl());

        $body = null;

        if ($this->body !== null) {
            $body = (string) json_encode($this->body, JSON_THROW_ON_ERROR);

            if ($this->getHeader('Content-Type') === null) {
                $this->setHeader('Content-Type', 'application/json');
            }
        }

        foreach ($this->headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($body !== null) {
            $request = $request->withBody($this->streamFactory->createStream($body));
        }

        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new PostgrestException('PostgREST transport error: '.$e->getMessage(), previous: $e);
        }

        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        $count = $this->parseCount($response->getHeaderLine('Content-Range'));

        if ($status < 200 || $status >= 300) {
            return $this->handleErrorResponse($response, $raw, $status, $count);
        }

        if ($this->method === 'HEAD' || $raw === '') {
            $data = null;
        } elseif ($this->isCsv || ($this->isExplain && str_contains($response->getHeaderLine('Content-Type'), 'text/plain'))) {
            $data = $raw;
        } else {
            try {
                $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new PostgrestException(
                    'Failed to decode PostgREST response: '.$e->getMessage(),
                    status: $status,
                    responseBody: $raw,
                    previous: $e,
                );
            }
        }

        return new PostgrestResponse(
            data: $data,
            status: $status,
            count: $count,
            rawResponse: $response,
        );
    }

    protected function appendQueryParam(string $key, string $value): void
    {
        $this->queryParams[] = [$key, $value];
    }

    protected function setQueryParam(string $key, string $value): void
    {
        $queryParams = [];

        foreach ($this->queryParams as $queryParam) {
            if ($queryParam[0] !== $key) {
                $queryParams[] = $queryParam;
            }
        }

        $queryParams[] = [$key, $value];
        $this->queryParams = $queryParams;
    }

    protected function appendPrefer(string $directive): void
    {
        $current = $this->getHeader('Prefer');
        $directives = $current === null || trim($current) === ''
            ? []
            : array_map('trim', explode(',', $current));

        if (! in_array($directive, $directives, true)) {
            $directives[] = $directive;
        }

        $this->setHeader('Prefer', implode(',', $directives));
    }

    protected function setHeader(string $name, string $value): void
    {
        foreach (array_keys($this->headers) as $existingName) {
            if (strcasecmp($existingName, $name) === 0) {
                unset($this->headers[$existingName]);
            }
        }

        $this->headers[$name] = $value;
    }

    protected function getHeader(string $name): ?string
    {
        foreach ($this->headers as $existingName => $value) {
            if (strcasecmp($existingName, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    protected function formatFilterValue(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return $this->formatListArray($value);
            }

            return $this->encodeJson($value);
        }

        return $this->encodeJson($value);
    }

    /**
     * @param  list<mixed>  $values
     */
    protected function formatListArray(array $values): string
    {
        $items = [];

        foreach ($values as $value) {
            $items[] = $this->formatArrayElement($value);
        }

        return '{'.implode(',', $items).'}';
    }

    protected static function cleanColumns(string $columns): string
    {
        $cleaned = '';
        $quoted = false;
        $length = strlen($columns);

        for ($index = 0; $index < $length; $index++) {
            $character = $columns[$index];

            if ($character === '"') {
                $quoted = ! $quoted;
                $cleaned .= $character;

                continue;
            }

            if (! $quoted && preg_match('/\s/', $character) === 1) {
                continue;
            }

            $cleaned .= $character;
        }

        return $cleaned;
    }

    private function buildUrl(): string
    {
        if ($this->queryParams === []) {
            return $this->url;
        }

        $pairs = [];

        foreach ($this->queryParams as [$key, $value]) {
            $pairs[] = rawurlencode($key).'='.rawurlencode($value);
        }

        return $this->url.'?'.implode('&', $pairs);
    }

    private function parseCount(string $contentRange): ?int
    {
        if (preg_match('/\/(\d+)$/', $contentRange, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function handleErrorResponse(
        ResponseInterface $response,
        string $raw,
        int $status,
        ?int $count,
    ): PostgrestResponse {
        $decoded = json_decode($raw, true);
        $payload = is_array($decoded) ? $decoded : [];

        $messageValue = $payload['message'] ?? null;
        $codeValue = $payload['code'] ?? null;
        $detailsValue = $payload['details'] ?? null;
        $hintValue = $payload['hint'] ?? null;

        $message = is_string($messageValue)
            ? $messageValue
            : "PostgREST request failed with status {$status}";
        $errorCode = is_string($codeValue) ? $codeValue : null;
        $details = is_string($detailsValue) ? $detailsValue : null;
        $hint = is_string($hintValue) ? $hintValue : null;

        if (
            $this->isMaybeSingle
            && $status === 406
            && $errorCode === 'PGRST116'
            && $details !== null
            && str_contains($details, '0 rows')
        ) {
            return new PostgrestResponse(
                data: null,
                status: 200,
                count: $count,
                rawResponse: $response,
            );
        }

        throw new PostgrestException(
            $message,
            status: $status,
            responseBody: $raw,
            errorCode: $errorCode,
            details: $details,
            hint: $hint,
        );
    }

    private function formatArrayElement(mixed $value): string
    {
        $formatted = $this->formatFilterValue($value);

        if ($formatted === '' || strpbrk($formatted, '{},"\\') !== false || preg_match('/\s/', $formatted) === 1) {
            return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $formatted).'"';
        }

        return $formatted;
    }

    private function encodeJson(mixed $value): string
    {
        return (string) json_encode($value, JSON_THROW_ON_ERROR);
    }
}
