# Vastorg for Laravel

Use the `Vastorg` facade to quote shipments, book them, read tracking and documents, request cancellation, and manage courier pickups. Each of the ten methods calls the [Vastorg PHP SDK](https://github.com/jojeringnax/vastorg-php) with the same request and response fields as [Vastorg API v1](https://www.vastorg.com/en/docs/api/v1).

```php
use Jojeringnax\VastorgLaravel\Facades\Vastorg;

$page = Vastorg::listShipments(['limit' => 5]);
foreach ($page['data'] as $shipment) {
    echo $shipment['reference'].' '.$shipment['status'].PHP_EOL;
}
```

## Install and configure

Requires Laravel 12 or 13, PHP 8.3 or later in the PHP 8 series and Composer 2. The direct facade methods are available from v0.1.1. To install from the public GitHub tags before Packagist indexing, run these commands from your application root.

```sh
composer config repositories.vastorg-php vcs https://github.com/jojeringnax/vastorg-php.git
composer config repositories.laravel-vastorg vcs https://github.com/jojeringnax/laravel-vastorg.git
composer require "jojeringnax/laravel-vastorg:^0.1.1"
```

Once both packages are on Packagist, only the last command is needed. Composer installs the SDK automatically.

Set `VASTORG_API_KEY` in the server environment or local `.env`. A test key produces specimen labels. A live key can book billable shipments. After changing the key, rebuild any cached configuration and restart long-running workers. Keep access to the key that booked each shipment for subsequent requests.

Laravel discovers the provider automatically. If discovery is disabled, register `Jojeringnax\VastorgLaravel\VastorgServiceProvider::class` in `bootstrap/providers.php`. To customize [the configuration](config/vastorg.php), run `php artisan vendor:publish --tag=vastorg-config`.

## All ten operations

The [facade methods](src/Facades/Vastorg.php) use the operation names from the [OpenAPI specification](https://www.vastorg.com/docs/api/v1/openapi.json). The paths below are relative to `/api/v1`. Each method returns an associative array. Use the shipment UUID for `$id`.

| Laravel call | HTTP request | Result |
| --- | --- | --- |
| `Vastorg::createQuote($request)` | `POST /rates` | Service options, prices and cheapest eligible service |
| `Vastorg::createShipment($request, $idempotencyKey)` | `POST /shipments` | Booked shipment and pickup state |
| `Vastorg::listShipments($filters)` | `GET /shipments` | One page of shipments. Filters are optional |
| `Vastorg::getShipment($id)` | `GET /shipments/{id}` | Shipment, tracking, pickup and cancellation state |
| `Vastorg::getShipmentDocuments($id)` | `GET /shipments/{id}/documents` | Signed PDF links once `documents_ready` is true |
| `Vastorg::cancelShipment($id, ['reason' => 'Duplicate'])` | `POST /shipments/{id}/cancel` | Shipment after requesting cancellation. The reason is optional |
| `Vastorg::getPickupAvailability($query)` | `GET /pickup-availability` | Available collection dates and windows |
| `Vastorg::bookPickup($id, $window)` | `POST /shipments/{id}/pickup` | Shipment with the requested collection |
| `Vastorg::movePickup($id, $window)` | `PUT /shipments/{id}/pickup` | Shipment after rescheduling the collection |
| `Vastorg::cancelPickup($id)` | `DELETE /shipments/{id}/pickup` | Current shipment. If there is no booked collection, it stays unchanged |

For pagination, pass `next_cursor` as `cursor` with the same filters while `has_more` is true. Document links expire after one hour. Fetch them without the API key.

A cancellation can be pending with `cancellation.requested` set to `cancel`. Check for `status` equal to `voided` before treating a shipment as cancelled. If `pickup.status` is still `scheduled` after that, call `Vastorg::cancelPickup($id)` to cancel the collection.

Separate collection operations support FedEx and DHL. For availability, pass `['carrier' => 'dhl', 'postal_code' => '33250']` or, for FedEx, also supply `service_code` and `destination_country`. Choose an available date and supply Paris times in `$window`, for example `['date' => $date, 'ready_time' => '10:00', 'close_time' => '17:00']`. After a failed move, check the shipment again because the original collection may have been cancelled.

## Quote and book

This quote uses standard cartons. See the [request types](https://github.com/jojeringnax/vastorg-php/blob/v0.1.0/src/Schema.php) for other packaging options and fields.

```php
use Jojeringnax\VastorgLaravel\Facades\Vastorg;

$quote = Vastorg::createQuote([
    'origin' => ['country' => 'FR', 'city' => 'Épernay', 'postal_code' => '51200'],
    'destination' => ['country' => 'FR', 'city' => 'Paris', 'postal_code' => '75001'],
    'recipient_type' => 'individual',
    'items' => [['type' => 'still_red', 'bottles' => 6, 'abv' => 13.5, 'value_eur' => 120]],
    'packaging' => ['type' => 'own_cartons'],
    'insurance' => true,
    'pickup_type' => 'later',
]);
```

Booking requires a separate [shipment request](https://github.com/jojeringnax/vastorg-php#quote-and-book-in-test-mode) with full addresses and your accepted terms version. Vastorg recalculates the price at booking. Set `max_price_ttc` to enforce a ceiling in euros.

Persist the request and a unique idempotency key before the first attempt. Reuse the same body, booking key and API key on a retry. To inspect the replay flag, call `createShipmentWithMetadata` in place of `createShipment`. Both make a single booking request.

```php
use Jojeringnax\VastorgLaravel\Facades\Vastorg;

function bookSavedShipment(array $request, string $idempotencyKey): array
{
    $result = Vastorg::createShipmentWithMetadata($request, $idempotencyKey);

    return ['id' => $result->data['id'], 'replayed' => $result->replayed];
}
```

[SDK exceptions](https://github.com/jojeringnax/vastorg-php#failures-and-retries) pass through unchanged. An error can still refer to a booked shipment. When catching `Jojeringnax\Vastorg\Exception\ApiException` as `$error`, inspect `$error->shipmentId`, `$error->errorCode` and `$error->retryAfter` (seconds, when provided) before deciding how to recover. The application controls retries and tracking schedules.

## Inject the SDK or use grouped calls

The facade and Laravel's container resolve the same `Jojeringnax\Vastorg\Client`. Inject that class into services or job handlers to use the SDK directly. The original resource methods remain available. For example, `Vastorg::shipments()->get($id)` and `Vastorg::getShipment($id)` use the same SDK operation.

## Test without network access

Call `Vastorg::fake()` before resolving the service under test. The fake replaces the container binding and facade with an SDK client that uses a synthetic key and an in-memory transport. Previously injected clients keep their original transport.

```php
use Jojeringnax\VastorgLaravel\Facades\Vastorg;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

final class ShipmentTest extends TestCase
{
    public function test_it_reads_one_page(): void
    {
        $fake = Vastorg::fake()->respond([
            'object' => 'list', 'data' => [], 'has_more' => false, 'next_cursor' => null,
        ]);

        $page = Vastorg::listShipments(['limit' => 5]);

        $this->assertSame([], $page['data']);
        $fake->assertSent('GET', '/api/v1/shipments', static fn (RequestInterface $r): bool =>
            $r->getUri()->getQuery() === 'limit=5'
        );
        $fake->assertSentCount(1);
        $fake->assertNoPendingResponses();
    }
}
```

Chain `respond($body, $status, $headers)` to queue replies in request order. The SDK still encodes requests and parses the JSON responses. An unqueued request throws `UnexpectedValueException`. Use `assertNothingSent()` to verify a path that skips the API.

## Package checks

In a source checkout, register the PHP SDK repository with the first install command if needed, then run `composer install` and `composer check` for the Testbench suite and PHPStan. The tests need no Vastorg credentials. [GitHub Actions](.github/workflows/checks.yml) exercises both supported Laravel versions.
