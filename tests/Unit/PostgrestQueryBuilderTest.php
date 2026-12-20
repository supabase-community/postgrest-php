<?php

declare(strict_types=1);

namespace Supabase\Postgrest\Tests\Unit;

final class PostgrestQueryBuilderTest extends PostgrestTestCase
{
    public function test_select_cleans_whitespace_outside_quoted_identifiers(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select('id, name,   "full name"')
            ->execute();

        self::assertSame('select=id,name,"full name"', $this->query($this->lastRequest()));
    }

    public function test_select_with_head_uses_head_method(): void
    {
        $client = $this->makeClient();

        $client->from('items')->select('id', head: true)->execute();

        self::assertSame('HEAD', $this->lastRequest()->getMethod());
    }

    public function test_select_with_count_parses_content_range(): void
    {
        $this->httpClient = $this->mockClient($this->jsonResponse(200, '[]', '0-9/25'));
        $client = $this->makeClient();

        $response = $client->from('items')->select(count: 'exact')->execute();

        self::assertSame('count=exact', $this->lastRequest()->getHeaderLine('Prefer'));
        self::assertSame(25, $response->count);
    }

    public function test_select_appends_return_representation(): void
    {
        $client = $this->makeClient();

        $client->from('items')->insert(['name' => 'test'])->select()->execute();

        self::assertSame('return=representation', $this->lastRequest()->getHeaderLine('Prefer'));
    }

    public function test_insert_single_record(): void
    {
        $client = $this->makeClient();

        $client->from('items')->insert(['name' => 'test'])->execute();

        $request = $this->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('{"name":"test"}', (string) $request->getBody());
        self::assertSame('', $request->getUri()->getQuery());
    }

    public function test_insert_bulk_collects_columns(): void
    {
        $client = $this->makeClient();

        $client->from('items')->insert([
            ['name' => 'one', 'age' => 1],
            ['name' => 'two', 'age' => 2],
        ])->execute();

        $request = $this->lastRequest();
        self::assertSame('columns="name","age"', $this->query($request));
        self::assertSame('[{"name":"one","age":1},{"name":"two","age":2}]', (string) $request->getBody());
    }

    public function test_insert_with_default_to_null_false_adds_missing_default(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->insert(['name' => 'test'], count: 'exact', defaultToNull: false)
            ->execute();

        self::assertSame('missing=default,count=exact', $this->lastRequest()->getHeaderLine('Prefer'));
    }

    public function test_upsert_with_conflict_and_ignore_duplicates(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->upsert(
                [['id' => 1, 'name' => 'one'], ['id' => 2, 'name' => 'two']],
                onConflict: 'id',
                ignoreDuplicates: true,
                count: 'planned',
                defaultToNull: false,
            )
            ->execute();

        $request = $this->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            'on_conflict=id&columns="id","name"',
            $this->query($request),
        );
        self::assertSame(
            'resolution=ignore-duplicates,missing=default,count=planned',
            $request->getHeaderLine('Prefer'),
        );
    }

    public function test_upsert_merges_duplicates_by_default(): void
    {
        $client = $this->makeClient();

        $client->from('items')->upsert(['id' => 1, 'name' => 'one'])->execute();

        self::assertSame(
            'resolution=merge-duplicates',
            $this->lastRequest()->getHeaderLine('Prefer'),
        );
    }

    public function test_update_sends_patch_request(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->update(['name' => 'updated'], count: 'exact')
            ->execute();

        $request = $this->lastRequest();
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame('{"name":"updated"}', (string) $request->getBody());
        self::assertSame('count=exact', $request->getHeaderLine('Prefer'));
    }

    public function test_delete_sends_delete_request(): void
    {
        $client = $this->makeClient();

        $client->from('items')->delete(count: 'exact')->execute();

        $request = $this->lastRequest();
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('', (string) $request->getBody());
        self::assertSame('count=exact', $request->getHeaderLine('Prefer'));
    }
}
