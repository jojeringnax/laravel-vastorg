# Vastorg for Laravel

Laravel 12 and 13 applications can inject the [Vastorg PHP SDK](https://github.com/jojeringnax/vastorg-php) or call the same client through a facade. The package adds configuration, automatic discovery and an offline test fake. Your application decides when to book, retry or poll a shipment.

## Install

Run this in a Laravel application with PHP 8.3 or later in the PHP 8 series and Composer 2. Composer installs the SDK as a dependency.

```sh
composer require "jojeringnax/laravel-vastorg:^0.1"
```

Set `VASTORG_API_KEY` in the server environment or local `.env`. Start with a Vastorg test key. The [key selects test or live mode](https://www.vastorg.com/en/docs/api/v1).

Laravel discovers the provider automatically. If your application disables discovery, add `Jojeringnax\VastorgLaravel\VastorgServiceProvider::class` to `bootstrap/providers.php`. Publishing is optional. Run `php artisan vendor:publish --tag=vastorg-config` to customize [the configuration](config/vastorg.php).

## Read shipments

Inject the SDK client into a service or job handler. Laravel resolves the client on first use and reuses it for the same application instance. After a key change, rebuild any cached configuration and restart long-running workers.

```php
use Jojeringnax\Vastorg\Client;

final class RecentShipments
{
    public function __construct(private Client $client) {}

    public function firstPage(): array
    {
        return $this->client->shipments()->list(['limit' => 5]);
    }
}
```

The facade exposes the same `rates()`, `shipments()` and `pickups()` methods. Use the [SDK guide](https://github.com/jojeringnax/vastorg-php#readme) for payloads, booking idempotency and error handling. SDK exceptions pass through unchanged.

```php
use Jojeringnax\VastorgLaravel\Facades\Vastorg;

$page = Vastorg::shipments()->list(['limit' => 5]);
$shipments = $page['data'];
```

## Test without network access

In a Laravel PHPUnit test, call `Vastorg::fake()` before resolving the service under test. The fake replaces the container binding and facade with an SDK client that uses a synthetic key and an in-memory transport. Previously injected clients keep their original transport.

Import `RecentShipments` from your application alongside these `use` statements at the top of the test file. Place the code beginning with `$fake` inside a test method.

```php
use Jojeringnax\VastorgLaravel\Facades\Vastorg;
use Psr\Http\Message\RequestInterface;

$fake = Vastorg::fake()->respond([
    'object' => 'list',
    'data' => [],
    'has_more' => false,
    'next_cursor' => null,
]);

$page = app(RecentShipments::class)->firstPage();

$this->assertSame([], $page['data']);
$fake->assertSent('GET', '/api/v1/shipments', static fn (RequestInterface $r): bool =>
    $r->getUri()->getQuery() === 'limit=5'
);
$fake->assertSentCount(1);
$fake->assertNoPendingResponses();
```

Chain `respond($body, $status, $headers)` to queue replies in request order. The SDK still encodes requests and parses the JSON responses. An unqueued request throws `UnexpectedValueException`. Use `assertNothingSent()` to verify a path that skips the API.

## Package checks

From the repository root, run `composer install` and `composer check` for the Testbench suite and PHPStan. The tests need no Vastorg credentials. [GitHub Actions](.github/workflows/checks.yml) exercises both supported Laravel versions.
