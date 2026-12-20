<?php

declare(strict_types=1);

namespace Supabase\Postgrest\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use Supabase\Postgrest\PostgrestFilterBuilder;

final class PostgrestFilterBuilderTest extends PostgrestTestCase
{
    public function test_duplicate_query_keys_are_preserved_for_same_column(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->gte('age', 18)
            ->lt('age', 65)
            ->execute();

        self::assertSame(
            'select=*&age=gte.18&age=lt.65',
            $this->query($this->lastRequest()),
        );
    }

    public function test_comparison_operators(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->eq('a', 'one')
            ->neq('b', 'two')
            ->gt('c', 3)
            ->gte('d', 4)
            ->lt('e', 5)
            ->lte('f', 6)
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('a=eq.one', $query);
        self::assertStringContainsString('b=neq.two', $query);
        self::assertStringContainsString('c=gt.3', $query);
        self::assertStringContainsString('d=gte.4', $query);
        self::assertStringContainsString('e=lt.5', $query);
        self::assertStringContainsString('f=lte.6', $query);
    }

    public function test_pattern_and_null_operators(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->like('name', 'A%')
            ->ilike('email', '%@EXAMPLE.COM')
            ->is('deleted_at', null)
            ->is('active', true)
            ->is('archived', false)
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('name=like.A%', $query);
        self::assertStringContainsString('email=ilike.%@EXAMPLE.COM', $query);
        self::assertStringContainsString('deleted_at=is.null', $query);
        self::assertStringContainsString('active=is.true', $query);
        self::assertStringContainsString('archived=is.false', $query);
    }

    public function test_in_quotes_values_containing_special_characters(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->in('id', [1, 'a,b', 'c(d)', 'e"f', 'g\\h'])
            ->execute();

        self::assertStringContainsString(
            'id=in.(1,"a,b","c(d)","e\\"f","g\\\\h")',
            $this->query($this->lastRequest()),
        );
    }

    public function test_contains_and_contained_by_format_values(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->contains('tags', ['a', 'b'])
            ->contains('metadata', ['key' => 'value'])
            ->containedBy('other_tags', '{"a","b"}')
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('tags=cs.{a,b}', $query);
        self::assertStringContainsString('metadata=cs.{"key":"value"}', $query);
        self::assertStringContainsString('other_tags=cd.{"a","b"}', $query);
    }

    public function test_overlaps_formats_values(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->overlaps('tags', ['a', 'b'])
            ->overlaps('metadata', ['a' => 1])
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('tags=ov.{a,b}', $query);
        self::assertStringContainsString('metadata=ov.{"a":1}', $query);
    }

    public function test_range_operators(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->rangeGt('a', '[1,5)')
            ->rangeGte('b', '[1,5]')
            ->rangeLt('c', '(1,5)')
            ->rangeLte('d', '(1,5]')
            ->rangeAdjacent('e', '[1,5]')
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('a=sr.[1,5)', $query);
        self::assertStringContainsString('b=nxl.[1,5]', $query);
        self::assertStringContainsString('c=sl.(1,5)', $query);
        self::assertStringContainsString('d=nxr.(1,5]', $query);
        self::assertStringContainsString('e=adj.[1,5]', $query);
    }

    public function test_text_search_variants(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->textSearch('body', 'hello')
            ->textSearch('title', 'world', config: 'english', type: 'plain')
            ->textSearch('summary', 'exact', config: 'spanish', type: 'phrase')
            ->textSearch('content', 'fast', type: 'websearch')
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('body=fts.hello', $query);
        self::assertStringContainsString('title=plfts(english).world', $query);
        self::assertStringContainsString('summary=phfts(spanish).exact', $query);
        self::assertStringContainsString('content=wfts.fast', $query);
    }

    public function test_match_applies_equality_filters(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->match(['a' => 1, 'b' => 'two'])
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('a=eq.1', $query);
        self::assertStringContainsString('b=eq.two', $query);
    }

    public function test_not_and_filter(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->not('name', 'is', 'null')
            ->filter('score', 'gte', 10)
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('name=not.is.null', $query);
        self::assertStringContainsString('score=gte.10', $query);
    }

    public function test_or_filter_with_and_without_referenced_table(): void
    {
        $client = $this->makeClient();

        $client->from('items')
            ->select()
            ->or('a.eq.1,b.eq.2')
            ->or('c.eq.3,d.eq.4', referencedTable: 'children')
            ->execute();

        $query = $this->query($this->lastRequest());

        self::assertStringContainsString('or=(a.eq.1,b.eq.2)', $query);
        self::assertStringContainsString('children.or=(c.eq.3,d.eq.4)', $query);
    }

    #[DataProvider('conditionalFilterProvider')]
    public function test_filters_can_be_chained_conditionally(bool $shouldFilter, string $expectedQuery): void
    {
        $client = $this->makeClient();
        $builder = $client->from('items')->select();

        if ($shouldFilter) {
            $builder = $builder->eq('active', true);
        }

        self::assertInstanceOf(PostgrestFilterBuilder::class, $builder);
        self::assertSame($builder, $builder->gt('id', 0));

        $builder->execute();

        $request = $this->lastRequest();
        self::assertInstanceOf(RequestInterface::class, $request);
        self::assertSame($expectedQuery, $this->query($request));
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function conditionalFilterProvider(): iterable
    {
        yield 'filter applied' => [true, 'select=*&active=eq.true&id=gt.0'];
        yield 'filter skipped' => [false, 'select=*&id=gt.0'];
    }
}
