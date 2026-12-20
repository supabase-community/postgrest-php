# Changelog

## 0.1.0

- Complete rewrite of the PostgREST client for PHP 8.3+.
- PSR-18 HTTP client and PSR-17 factory support through `php-http/discovery`.
- Immutable `PostgrestClient` with `from()`, `schema()` and `rpc()`.
- Query builder support for `select()`, `insert()`, `upsert()`, `update()` and `delete()`.
- Fluent filter builder with comparison, pattern, null, set, range, text-search, `not`, `or` and generic filters.
- Transform builder support for ordering, limits, ranges, `single()`, `maybeSingle()`, CSV, GeoJSON and EXPLAIN.
- Duplicate query parameters are preserved, allowing multiple filters on the same column.
- Bulk insert/upsert column collection.
- `PostgrestException` with HTTP status, response body and PostgREST error metadata.
- `PostgrestResponse` exposes decoded data, status, count and the raw PSR-7 response.
- PHPStan level `max`, Laravel Pint and PHPUnit 11.5 tooling.
