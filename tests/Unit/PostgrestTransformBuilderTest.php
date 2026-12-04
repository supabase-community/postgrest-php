<?php

declare(strict_types=1);

namespace Supabase\Postgrest\Tests\Unit;

use Psr\Http\Client\ClientExceptionInterface;
use Supabase\Postgrest\Exception\PostgrestException;

final class PostgrestTransformBuilderTest extends PostgrestTestCase
{
    public function test_order_single_column(): void
    {
        $client = $this->makeClient();

        $client->from('items')->select()->order('name')->execute();

        self::assertSame('select=*&order=name.asc.nullslast', $this->query($this->lastRequest()));
    }

    public function test_order_multiple_columns_appends_to_same_query_key(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->order('name')
            ->order('age', ascending: false, nullsFirst: true)
            ->execute();

        self::assertSame(
            'select=*&order=name.asc.nullslast,age.desc.nullsfirst',
            $this->query($this->lastRequest()),
        );
    }

    public function test_order_referenced_table(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->order('name', referencedTable: 'children')
            ->execute();

        self::assertSame(
            'select=*&children.order=name.asc.nullslast',
            $this->query($this->lastRequest()),
        );
    }

    public function test_limit_and_range(): void
    {
        $client = $this->makeClient();

        $client->from('items')->select()->limit(5)->execute();
        self::assertSame('select=*&limit=5', $this->query($this->lastRequest()));

        $client->from('items')->select()->range(10, 19)->execute();
        self::assertSame('select=*&offset=10&limit=10', $this->query($this->lastRequest()));

        $client->from('children')->select()->range(0, 4, referencedTable: 'items')->execute();
        self::assertSame(
            'select=*&items.offset=0&items.limit=5',
            $this->query($this->lastRequest()),
        );
    }

    public function test_single_sets_object_accept_header(): void
    {
        $client = $this->makeClient();

        $client->from('items')->select()->single()->execute();

        self::assertSame(
            'application/vnd.pgrst.object+json',
            $this->lastRequest()->getHeaderLine('Accept'),
        );
    }

    public function test_maybe_single_returns_null_for_zero_rows(): void
    {
        $this->httpClient = $this->mockClient($this->jsonResponse(
            406,
            '{"message":"JSON object requested, multiple (or no) rows returned","details":"The result contains 0 rows","hint":null,"code":"PGRST116"}',
        ));
        $client = $this->makeClient();

        $response = $client->from('items')->select()->maybeSingle()->execute();

        self::assertNull($response->data);
        self::assertSame(200, $response->status);
        self::assertSame(406, $response->rawResponse->getStatusCode());
    }

    public function test_maybe_single_throws_for_multiple_rows(): void
    {
        $this->httpClient = $this->mockClient($this->jsonResponse(
            406,
            '{"message":"JSON object requested, multiple (or no) rows returned","details":"The result contains 2 rows","hint":null,"code":"PGRST116"}',
        ));
        $client = $this->makeClient();

        $exception = null;

        try {
            $client->from('items')->select()->maybeSingle()->execute();
        } catch (PostgrestException $caught) {
            $exception = $caught;
        }

        if (! $exception instanceof PostgrestException) {
            throw new \RuntimeException('Expected a PostgrestException.');
        }

        self::assertSame(406, $exception->status);
        self::assertSame('PGRST116', $exception->errorCode);
        self::assertSame('The result contains 2 rows', $exception->details);
    }

    public function test_csv_returns_raw_string(): void
    {
        $this->httpClient = $this->mockClient($this->response(200, "id,name\n1,test", [
            'Content-Type' => 'text/csv',
        ]));
        $client = $this->makeClient();

        $response = $client->from('items')->select()->csv()->execute();

        self::assertSame("id,name\n1,test", $response->data);
        self::assertSame('text/csv', $this->lastRequest()->getHeaderLine('Accept'));
    }

    public function test_geojson_sets_geo_json_accept_header(): void
    {
        $client = $this->makeClient();

        $client->from('items')->select()->geojson()->execute();

        self::assertSame(
            'application/geo+json',
            $this->lastRequest()->getHeaderLine('Accept'),
        );
    }

    public function test_explain_sets_plan_accept_header_and_returns_text(): void
    {
        $this->httpClient = $this->mockClient($this->response(200, 'Seq Scan', [
            'Content-Type' => 'text/plain',
        ]));
        $client = $this->makeClient();

        $response = $client->from('items')
            ->select()
            ->explain(analyze: true, verbose: true)
            ->execute();

        self::assertSame(
            'application/vnd.pgrst.plan+text; for="application/json"; options=analyze|verbose',
            $this->lastRequest()->getHeaderLine('Accept'),
        );
        self::assertSame('Seq Scan', $response->data);
    }

    public function test_http_error_payload_is_parsed_into_exception(): void
    {
        $this->httpClient = $this->mockClient($this->jsonResponse(
            400,
            '{"message":"Invalid filter","code":"PGRST100","details":"Unsupported operator","hint":"Check the filter"}',
        ));
        $client = $this->makeClient();

        $exception = null;

        try {
            $client->from('items')->select()->execute();
        } catch (PostgrestException $caught) {
            $exception = $caught;
        }

        if (! $exception instanceof PostgrestException) {
            throw new \RuntimeException('Expected a PostgrestException.');
        }

        self::assertSame('Invalid filter', $exception->getMessage());
        self::assertSame(400, $exception->status);
        self::assertSame('PGRST100', $exception->errorCode);
        self::assertSame('Unsupported operator', $exception->details);
        self::assertSame('Check the filter', $exception->hint);
    }

    public function test_with_header_sets_custom_header(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->withHeader('X-Trace-Id', 'abc-123')
            ->execute();

        self::assertSame('abc-123', $this->lastRequest()->getHeaderLine('X-Trace-Id'));
    }

    public function test_transport_exception_is_wrapped(): void
    {
        $this->httpClient = $this->mockClient($this->response(200));
        $this->httpClient->setDefaultException(
            new class('network down') extends \RuntimeException implements ClientExceptionInterface {},
        );
        $client = $this->makeClient();

        $this->expectException(PostgrestException::class);
        $this->expectExceptionMessage('PostgREST transport error: network down');

        $client->from('items')->select()->execute();
    }
}
