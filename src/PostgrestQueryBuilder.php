<?php

declare(strict_types=1);

namespace Supabase\Postgrest;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

final readonly class PostgrestQueryBuilder
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        private string $url,
        private array $headers,
        private string $schema,
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
    ) {}

    public function select(
        string $columns = '*',
        bool $head = false,
        ?string $count = null,
    ): PostgrestFilterBuilder {
        $directives = [];

        if ($count !== null) {
            $directives[] = "count={$count}";
        }

        return $this->filterBuilder(
            method: $head ? 'HEAD' : 'GET',
            headers: self::withPrefer($this->headers, $directives),
            body: null,
            queryParams: [['select', self::cleanColumns($columns)]],
        );
    }

    /**
     * @param  array<mixed>  $values
     */
    public function insert(
        array $values,
        ?string $count = null,
        bool $defaultToNull = true,
    ): PostgrestFilterBuilder {
        $directives = [];

        if (! $defaultToNull) {
            $directives[] = 'missing=default';
        }

        if ($count !== null) {
            $directives[] = "count={$count}";
        }

        $queryParams = [];
        $columns = self::bulkColumns($values);

        if ($columns !== null) {
            $queryParams[] = ['columns', $columns];
        }

        return $this->filterBuilder(
            method: 'POST',
            headers: self::withPrefer($this->headers, $directives),
            body: $values,
            queryParams: $queryParams,
        );
    }

    /**
     * @param  array<mixed>  $values
     */
    public function upsert(
        array $values,
        ?string $onConflict = null,
        bool $ignoreDuplicates = false,
        ?string $count = null,
        bool $defaultToNull = true,
    ): PostgrestFilterBuilder {
        $directives = [
            $ignoreDuplicates ? 'resolution=ignore-duplicates' : 'resolution=merge-duplicates',
        ];

        if (! $defaultToNull) {
            $directives[] = 'missing=default';
        }

        if ($count !== null) {
            $directives[] = "count={$count}";
        }

        $queryParams = [];

        if ($onConflict !== null) {
            $queryParams[] = ['on_conflict', $onConflict];
        }

        $columns = self::bulkColumns($values);

        if ($columns !== null) {
            $queryParams[] = ['columns', $columns];
        }

        return $this->filterBuilder(
            method: 'POST',
            headers: self::withPrefer($this->headers, $directives),
            body: $values,
            queryParams: $queryParams,
        );
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values, ?string $count = null): PostgrestFilterBuilder
    {
        $directives = [];

        if ($count !== null) {
            $directives[] = "count={$count}";
        }

        return $this->filterBuilder(
            method: 'PATCH',
            headers: self::withPrefer($this->headers, $directives),
            body: $values,
        );
    }

    public function delete(?string $count = null): PostgrestFilterBuilder
    {
        $directives = [];

        if ($count !== null) {
            $directives[] = "count={$count}";
        }

        return $this->filterBuilder(
            method: 'DELETE',
            headers: self::withPrefer($this->headers, $directives),
            body: null,
        );
    }

    /**
     * @param  array<string, string>  $headers
     * @param  list<array{string, string}>  $queryParams
     */
    private function filterBuilder(
        string $method,
        array $headers,
        mixed $body,
        array $queryParams = [],
    ): PostgrestFilterBuilder {
        return new PostgrestFilterBuilder(
            url: $this->url,
            method: $method,
            headers: $headers,
            schema: $this->schema,
            body: $body,
            httpClient: $this->httpClient,
            requestFactory: $this->requestFactory,
            streamFactory: $this->streamFactory,
            queryParams: $queryParams,
        );
    }

    /**
     * @param  array<mixed>  $values
     */
    private static function bulkColumns(array $values): ?string
    {
        if ($values === [] || ! array_is_list($values)) {
            return null;
        }

        $keys = [];

        foreach ($values as $row) {
            if (! is_array($row) || $row === [] || array_is_list($row)) {
                return null;
            }

            foreach (array_keys($row) as $key) {
                if (is_string($key) && ! in_array($key, $keys, true)) {
                    $keys[] = $key;
                }
            }
        }

        if ($keys === []) {
            return null;
        }

        return implode(',', array_map(
            static fn (string $key): string => '"'.str_replace('"', '""', $key).'"',
            $keys,
        ));
    }

    /**
     * @param  array<string, string>  $headers
     * @param  list<string>  $directives
     * @return array<string, string>
     */
    private static function withPrefer(array $headers, array $directives): array
    {
        if ($directives === []) {
            return $headers;
        }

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

        foreach ($directives as $directive) {
            if (! in_array($directive, $current, true)) {
                $current[] = $directive;
            }
        }

        $headers['Prefer'] = implode(',', $current);

        return $headers;
    }

    private static function cleanColumns(string $columns): string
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
}
