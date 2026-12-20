<?php

declare(strict_types=1);

namespace Supabase\Postgrest\Tests\Unit;

use Supabase\Postgrest\Exception\InvalidOptionsException;
use Supabase\Postgrest\PostgrestClient;

final class PostgrestClientTest extends PostgrestTestCase
{
    public function test_invalid_url_throws_invalid_options_exception(): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage('Invalid PostgREST URL');

        new PostgrestClient(
            url: 'localhost:3000',
            httpClient: $this->httpClient,
            requestFactory: $this->factory,
            streamFactory: $this->factory,
        );
    }

    public function test_from_creates_query_builder_for_relation(): void
    {
        $client = $this->makeClient();

        $client->from('items')->select()->execute();

        $request = $this->lastRequest();
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/items', $request->getUri()->getPath());
        self::assertSame('select=*', $this->query($request));
    }

    public function test_schema_returns_new_client_with_schema(): void
    {
        $client = $this->makeClient();
        $private = $client->schema('private');

        self::assertNotSame($client, $private);

        $client->from('items')->select()->execute();
        self::assertSame('', $this->lastRequest()->getHeaderLine('Accept-Profile'));

        $private->from('items')->select()->execute();
        self::assertSame('private', $this->lastRequest()->getHeaderLine('Accept-Profile'));

        $private->from('items')->insert(['name' => 'test'])->execute();
        self::assertSame('private', $this->lastRequest()->getHeaderLine('Content-Profile'));
    }

    public function test_rpc_post_sends_params_as_json_body(): void
    {
        $client = $this->makeClient();

        $client->rpc('add_one', ['value' => 1])->execute();

        $request = $this->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/rpc/add_one', $request->getUri()->getPath());
        self::assertSame('{"value":1}', (string) $request->getBody());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
    }

    public function test_rpc_post_without_params_sends_empty_json_object(): void
    {
        $client = $this->makeClient();

        $client->rpc('ping')->execute();

        self::assertSame('{}', (string) $this->lastRequest()->getBody());
    }

    public function test_rpc_get_encodes_params_as_query_string(): void
    {
        $client = $this->makeClient();

        $client->rpc(
            'search',
            ['active' => true, 'ids' => [1, 2, 3], 'name' => 'demo'],
            get: true,
        )->execute();

        $request = $this->lastRequest();
        self::assertSame('GET', $request->getMethod());
        self::assertSame('active=true&ids={1,2,3}&name=demo', $this->query($request));
        self::assertSame('', (string) $request->getBody());
    }

    public function test_rpc_head_uses_head_method(): void
    {
        $client = $this->makeClient();

        $client->rpc('exists', ['id' => 1], head: true)->execute();

        $request = $this->lastRequest();
        self::assertSame('HEAD', $request->getMethod());
        self::assertSame('id=1', $this->query($request));
    }

    public function test_rpc_count_adds_prefer_header_and_parses_count(): void
    {
        $this->httpClient = $this->mockClient($this->jsonResponse(200, '[]', '0-0/42'));
        $client = $this->makeClient();

        $response = $client->rpc('list_items', count: 'exact')->execute();

        self::assertSame('count=exact', $this->lastRequest()->getHeaderLine('Prefer'));
        self::assertSame(42, $response->count);
    }
}
