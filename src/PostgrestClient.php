<?php

declare(strict_types=1);

namespace Supabase\Postgrest;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Supabase\Postgrest\Exception\InvalidOptionsException;

final readonly class PostgrestClient
{
    private string $url;

    private ClientInterface $httpClient;

    private RequestFactoryInterface $requestFactory;

    private StreamFactoryInterface $streamFactory;

    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        string $url,
        private array $headers = [],
        private string $schema = 'public',
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            throw new InvalidOptionsException("Invalid PostgREST URL: {$url}");
        }

        $this->url = rtrim($url, '/');
        $this->httpClient = $httpClient ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streamFactory = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
    }

    public function from(string $relation): PostgrestQueryBuilder
    {
        return new PostgrestQueryBuilder(
            url: "{$this->url}/{$relation}",
            headers: $this->headers,
            schema: $this->schema,
            httpClient: $this->httpClient,
            requestFactory: $this->requestFactory,
            streamFactory: $this->streamFactory,
        );
    }

    public function schema(string $schema): self
    {
        return new self(
            url: $this->url,
            headers: $this->headers,
            schema: $schema,
            httpClient: $this->httpClient,
            requestFactory: $this->requestFactory,
            streamFactory: $this->streamFactory,
        );
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  null|'exact'|'planned'|'estimated'  $count
     */
    public function rpc(
        string $fn,
        array $params = [],
        bool $head = false,
        ?string $count = null,
        bool $get = false,
    ): PostgrestFilterBuilder {
        $headers = $this->headers;

        if ($count !== null) {
            $headers = self::withPrefer($headers, "count={$count}");
        }

        $url = "{$this->url}/rpc/{$fn}";

        if ($head || $get) {
            $method = $head ? 'HEAD' : 'GET';
            $queryParams = [];

            foreach ($params as $key => $value) {
                $queryParams[] = [(string) $key, self::formatRpcValue($value)];
            }

            return new PostgrestFilterBuilder(
                url: $url,
                method: $method,
                headers: $headers,
                schema: $this->schema,
                body: null,
                httpClient: $this->httpClient,
                requestFactory: $this->requestFactory,
                streamFactory: $this->streamFactory,
                queryParams: $queryParams,
            );
        }

        return new PostgrestFilterBuilder(
            url: $url,
            method: 'POST',
            headers: $headers,
            schema: $this->schema,
            body: $params === [] ? new \stdClass : $params,
            httpClient: $this->httpClient,
            requestFactory: $this->requestFactory,
            streamFactory: $this->streamFactory,
        );
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private static function withPrefer(array $headers, string $directive): array
    {
        $current = [];

        foreach (array_keys($headers) as $name) {
            if (strcasecmp($name, 'Prefer') === 0) {
                $value = $headers[$name];
                unset($headers[$name]);

                if (trim($value) !== '') {
                    $current = array_map('trim', explode(',', $value));
                }

                break;
            }
        }

        if (! in_array($directive, $current, true)) {
            $current[] = $directive;
        }

        $headers['Prefer'] = implode(',', $current);

        return $headers;
    }

    private static function formatRpcValue(mixed $value): string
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
                return self::formatArrayLiteral($value);
            }

            return (string) json_encode($value, JSON_THROW_ON_ERROR);
        }

        return (string) json_encode($value, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<mixed>  $values
     */
    private static function formatArrayLiteral(array $values): string
    {
        $items = [];

        foreach ($values as $value) {
            $item = self::formatRpcValue($value);

            if ($item === '' || strpbrk($item, '{},"\\') !== false || preg_match('/\s/', $item) === 1) {
                $item = '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $item).'"';
            }

            $items[] = $item;
        }

        return '{'.implode(',', $items).'}';
    }
}
