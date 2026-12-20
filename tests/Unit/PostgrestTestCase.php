<?php

declare(strict_types=1);

namespace Supabase\Postgrest\Tests\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Supabase\Postgrest\PostgrestClient;

abstract class PostgrestTestCase extends TestCase
{
    protected TestHttpClient $httpClient;

    protected Psr17Factory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->factory = new Psr17Factory;
        $this->httpClient = $this->mockClient($this->response(200, '[]'));
    }

    protected function makeClient(?TestHttpClient $httpClient = null): PostgrestClient
    {
        return new PostgrestClient(
            url: 'http://localhost:3000',
            headers: ['apikey' => 'test-key'],
            schema: 'public',
            httpClient: $httpClient ?? $this->httpClient,
            requestFactory: $this->factory,
            streamFactory: $this->factory,
        );
    }

    /**
     * @param  array<string, string|string[]>  $headers
     */
    protected function response(int $status, string $body = '', array $headers = []): Response
    {
        return new Response($status, $headers, $body);
    }

    protected function mockClient(ResponseInterface $response): TestHttpClient
    {
        $client = new TestHttpClient($this->factory);
        $client->setDefaultResponse($response);

        return $client;
    }

    protected function jsonResponse(int $status, string $body, string $contentRange = ''): Response
    {
        $headers = ['Content-Type' => 'application/json'];

        if ($contentRange !== '') {
            $headers['Content-Range'] = $contentRange;
        }

        return $this->response($status, $body, $headers);
    }

    protected function lastRequest(): RequestInterface
    {
        $request = $this->httpClient->getLastRequest();

        if (! $request instanceof RequestInterface) {
            throw new \RuntimeException('No request was sent.');
        }

        return $request;
    }

    protected function query(RequestInterface $request): string
    {
        return rawurldecode($request->getUri()->getQuery());
    }
}
