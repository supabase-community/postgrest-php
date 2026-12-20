<?php

declare(strict_types=1);

namespace Supabase\Postgrest;

final class PostgrestFilterBuilder extends PostgrestTransformBuilder
{
    public function eq(string $column, mixed $value): self
    {
        return $this->filter($column, 'eq', $value);
    }

    public function neq(string $column, mixed $value): self
    {
        return $this->filter($column, 'neq', $value);
    }

    public function gt(string $column, mixed $value): self
    {
        return $this->filter($column, 'gt', $value);
    }

    public function gte(string $column, mixed $value): self
    {
        return $this->filter($column, 'gte', $value);
    }

    public function lt(string $column, mixed $value): self
    {
        return $this->filter($column, 'lt', $value);
    }

    public function lte(string $column, mixed $value): self
    {
        return $this->filter($column, 'lte', $value);
    }

    public function like(string $column, string $pattern): self
    {
        return $this->filter($column, 'like', $pattern);
    }

    public function ilike(string $column, string $pattern): self
    {
        return $this->filter($column, 'ilike', $pattern);
    }

    public function is(string $column, ?bool $value): self
    {
        $filterValue = match ($value) {
            true => 'true',
            false => 'false',
            null => 'null',
        };

        return $this->filter($column, 'is', $filterValue);
    }

    /**
     * @param  array<mixed>  $values
     */
    public function in(string $column, array $values): self
    {
        $items = [];

        foreach ($values as $value) {
            $item = $this->formatFilterValue($value);

            if ($item === '' || strpbrk($item, ',()"\\') !== false) {
                $item = '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $item).'"';
            }

            $items[] = $item;
        }

        return $this->filter($column, 'in', '('.implode(',', $items).')');
    }

    /**
     * @param  string|array<mixed>  $value
     */
    public function contains(string $column, string|array $value): self
    {
        return $this->filter($column, 'cs', $value);
    }

    /**
     * @param  string|array<mixed>  $value
     */
    public function containedBy(string $column, string|array $value): self
    {
        return $this->filter($column, 'cd', $value);
    }

    public function rangeGt(string $column, string $range): self
    {
        return $this->filter($column, 'sr', $range);
    }

    public function rangeGte(string $column, string $range): self
    {
        return $this->filter($column, 'nxl', $range);
    }

    public function rangeLt(string $column, string $range): self
    {
        return $this->filter($column, 'sl', $range);
    }

    public function rangeLte(string $column, string $range): self
    {
        return $this->filter($column, 'nxr', $range);
    }

    public function rangeAdjacent(string $column, string $range): self
    {
        return $this->filter($column, 'adj', $range);
    }

    /**
     * @param  string|array<mixed>  $value
     */
    public function overlaps(string $column, string|array $value): self
    {
        return $this->filter($column, 'ov', $value);
    }

    public function textSearch(
        string $column,
        string $query,
        ?string $config = null,
        ?string $type = null,
    ): self {
        $prefix = match ($type) {
            'plain' => 'plfts',
            'phrase' => 'phfts',
            'websearch' => 'wfts',
            default => 'fts',
        };

        $value = $config !== null
            ? "{$prefix}({$config}).{$query}"
            : "{$prefix}.{$query}";

        $this->appendQueryParam($column, $value);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function match(array $query): self
    {
        foreach ($query as $column => $value) {
            $this->eq($column, $value);
        }

        return $this;
    }

    public function not(string $column, string $operator, mixed $value): self
    {
        return $this->filter($column, "not.{$operator}", $value);
    }

    public function or(string $filters, ?string $referencedTable = null): self
    {
        $key = ($referencedTable !== null ? "{$referencedTable}." : '').'or';
        $this->appendQueryParam($key, "({$filters})");

        return $this;
    }

    public function filter(string $column, string $operator, mixed $value): self
    {
        $formattedValue = $this->formatFilterValue($value);
        $this->appendQueryParam($column, "{$operator}.{$formattedValue}");

        return $this;
    }
}
