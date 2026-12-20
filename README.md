# Supabase `postgrest-php`

A PSR-18 compatible PHP client for [PostgREST](https://postgrest.org/), the REST API that powers Supabase's database access.

## Requirements

- PHP 8.3 or newer
- A PSR-18 HTTP client and PSR-17 factories. [`php-http/discovery`](https://packagist.org/packages/php-http/discovery) automatically discovers installed implementations.

## Installation

```bash
composer require supabase/postgrest-php
```

## Connecting

Pass the base URL of your PostgREST instance and the headers required by your project. For Supabase, include the `apikey` and `Authorization` headers.

```php
<?php

declare(strict_types=1);

use Supabase\Postgrest\PostgrestClient;

$client = new PostgrestClient(
    url: 'https://<project-ref>.supabase.co/rest/v1',
    headers: [
        'apikey' => '<anon-or-service-role-key>',
        'Authorization' => 'Bearer <anon-or-service-role-key>',
    ],
);
```

You can inject any PSR-18 client and PSR-17 factories if you prefer not to use discovery:

```php
$client = new PostgrestClient(
    url: 'https://<project-ref>.supabase.co/rest/v1',
    headers: ['apikey' => '<key>'],
    httpClient: $httpClient,
    requestFactory: $requestFactory,
    streamFactory: $streamFactory,
);
```

## Querying data

```php
$response = $client
    ->from('countries')
    ->select('id, name')
    ->eq('name', 'Algeria')
    ->order('name')
    ->limit(10)
    ->execute();

$countries = $response->data;
```

Filters can be chained. Repeating a filter on the same column preserves both conditions:

```php
$client
    ->from('people')
    ->select()
    ->gte('age', 18)
    ->lt('age', 65)
    ->execute();
```

### Single rows and counts

```php
$row = $client
    ->from('countries')
    ->select()
    ->eq('id', 1)
    ->single()
    ->execute()
    ->data;

$maybeRow = $client
    ->from('countries')
    ->select()
    ->eq('id', 999)
    ->maybeSingle()
    ->execute()
    ->data; // null when no row matches

$response = $client
    ->from('countries')
    ->select(count: 'exact')
    ->execute();

$total = $response->count;
```

## Writing data

### Insert

```php
$client->from('countries')->insert([
    'name' => 'Armenia',
])->execute();

// Bulk insert
$client->from('countries')->insert([
    ['name' => 'Germany'],
    ['name' => 'Indonesia'],
])->execute();

// Return the inserted rows
$inserted = $client
    ->from('countries')
    ->insert(['name' => 'Armenia'])
    ->select()
    ->execute()
    ->data;
```

### Update

```php
$client
    ->from('countries')
    ->update(['name' => 'Armenia (updated)'])
    ->eq('id', 1)
    ->execute();
```

### Upsert

```php
$client
    ->from('countries')
    ->upsert(['id' => 1, 'name' => 'Armenia'], onConflict: 'id')
    ->execute();

$client
    ->from('countries')
    ->upsert(
        [['id' => 1, 'name' => 'Armenia']],
        onConflict: 'id',
        ignoreDuplicates: true,
    )
    ->execute();
```

### Delete

```php
$client
    ->from('countries')
    ->delete()
    ->eq('id', 1)
    ->execute();
```

## Calling database functions

```php
$result = $client
    ->rpc('add_one_each', ['arr' => [1, 2, 3]])
    ->execute()
    ->data;

// Pass parameters in the query string instead of the request body
$client
    ->rpc('search_countries', ['term' => 'Arm'], get: true)
    ->execute();
```

## Selecting a PostgreSQL schema

The client is immutable: `schema()` returns a new client.

```php
$private = $client->schema('private');

$private->from('secrets')->select()->execute();
```

## Error handling

PostgREST errors and PSR-18 transport failures are reported as `Supabase\Postgrest\Exception\PostgrestException`. The exception exposes the HTTP status, response body and PostgREST error fields.

```php
use Supabase\Postgrest\Exception\PostgrestException;

try {
    $client->from('countries')->select()->execute();
} catch (PostgrestException $exception) {
    echo $exception->getMessage();
    echo $exception->status;
    echo $exception->errorCode;
    echo $exception->details;
    echo $exception->hint;
}
```

Invalid client options, such as a URL without an `http://` or `https://` scheme, throw `Supabase\Postgrest\Exception\InvalidOptionsException`.

## Response object

`execute()` returns a `Supabase\Postgrest\PostgrestResponse`:

```php
$response->data;        // Decoded JSON, raw text for CSV/EXPLAIN, or null
$response->status;      // HTTP status code
$response->count;       // Count parsed from Content-Range, when requested
$response->rawResponse; // The PSR-7 ResponseInterface
```

## Migration from `0.0.x`

Version `0.1.0` is a complete rewrite of the client API.

- The client is now constructed with a PostgREST **base URL** instead of a project reference and API key.
- Authentication headers must be passed explicitly through the `headers` array.
- Guzzle and `spatie/url` are no longer required. The client uses PSR-18/PSR-17 interfaces.
- HTTP errors throw `PostgrestException` instead of returning an error on the response object.
- Filter and transform methods return the builder, so conditional chaining works naturally.
- PHP 8.3 or newer is required.

The files under `examples/` document the previous `0.0.x` API and are not part of the `0.1.0` release.

## Development

```bash
composer install
composer format -- --test
composer analyse
composer test
```
