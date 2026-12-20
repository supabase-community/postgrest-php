<?php

declare(strict_types=1);

namespace Supabase\Postgrest\Tests\Unit;

use Http\Mock\Client;
use Psr\Http\Client\ClientInterface;

final class TestHttpClient extends Client implements ClientInterface {}
