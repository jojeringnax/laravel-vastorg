<?php

declare(strict_types=1);

namespace Jojeringnax\VastorgLaravel\Tests;

use InvalidArgumentException;
use Jojeringnax\Vastorg\Exception\ApiException;
use Jojeringnax\VastorgLaravel\Facades\Vastorg;
use Jojeringnax\VastorgLaravel\VastorgServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

final class OperationsTest extends TestCase
{
    private const ID = '01b6bc3a-5115-4a81-acac-14f3faafec8d';
    private const PATH = '/api/v1/shipments/'.self::ID;
    private const IDEMPOTENCY_KEY = 'order-901';
    private const ORIGIN = ['country' => 'FR', 'city' => 'Épernay', 'postal_code' => '51200'];
    private const DESTINATION = ['country' => 'FR', 'city' => 'Paris', 'postal_code' => '75001'];
    private const GOODS = [
        'recipient_type' => 'individual',
        'items' => [['type' => 'still_red', 'bottles' => 6, 'abv' => 13.5, 'value_eur' => 120]],
        'packaging' => ['type' => 'own_cartons'],
        'insurance' => false,
    ];
    private const BOOKING = self::GOODS + [
        'shipper' => self::ORIGIN + [
            'name' => 'Alice Martin', 'street1' => '2 rue Exemple',
            'phone' => '+33100000000', 'email' => 'alice@example.com',
        ],
        'recipient' => self::DESTINATION + [
            'name' => 'Bob Martin', 'street1' => '3 rue Exemple',
            'phone' => '+33100000001', 'email' => 'bob@example.com',
        ],
        'service' => ['mode' => 'cheapest'],
        'pickup' => ['type' => 'later'],
        'accepted_terms_version' => '2026-10',
    ];
    private const PRICE = [
        'currency' => 'EUR', 'transport' => 25, 'insurance' => 0, 'packing' => 0, 'broker_fee' => 0,
        'excise_duty' => 0, 'excise_fee' => 0, 'ddp_duties' => 0, 'ddp_fee' => 0,
        'subtotal_ht' => 25, 'vat' => 5, 'total_ttc' => 30,
    ];
    private const SERVICE = ['carrier' => 'dhl', 'service_code' => 'N', 'account_kind' => null];
    private const SHIPMENT = self::SERVICE + [
        'object' => 'shipment', 'id' => self::ID, 'reference' => 'VAS-S-123', 'status' => 'label_created',
        'test' => false, 'service_name' => 'Express Domestic', 'dropoff' => false,
        'tracking_number' => '1234567890', 'tracking_url' => 'https://example.com/track/1234567890',
        'tracking' => [
            'status' => 'created', 'detail' => null, 'estimated_delivery' => null,
            'delivered_on' => null, 'checked_at' => '2026-12-16T10:01:00Z',
        ],
        'ddp' => false, 'ddp_priced' => false, 'price' => self::PRICE, 'documents_ready' => true,
        'pickup' => [
            'type' => 'later', 'status' => null, 'date' => null,
            'ready_time' => null, 'close_time' => null, 'confirmation' => null,
        ],
        'cancellation' => ['requested' => null, 'requested_at' => null],
        'created_at' => '2026-12-16T10:00:00Z',
    ];

    protected function getPackageProviders($app): array
    {
        return [VastorgServiceProvider::class];
    }

    public static function operations(): iterable
    {
        $rate = self::GOODS + ['origin' => self::ORIGIN, 'destination' => self::DESTINATION, 'pickup_type' => 'later'];
        $quote = [
            'object' => 'quote', 'quoted_at' => '2026-12-16T09:59:00Z', 'estimated' => false,
            'pricing_tier' => 'member', 'cheapest' => self::SERVICE, 'unavailable_carriers' => [],
            'options' => [self::SERVICE + [
                'carrier_name' => 'DHL Express', 'service_name' => 'Express Domestic', 'transit_days' => 1,
                'dropoff' => false, 'pickup_types' => ['collection', 'later'], 'ddp_priced' => false, 'price' => self::PRICE,
            ]],
        ];
        yield 'createQuote' => [fn () => Vastorg::createQuote($rate), 'POST', '/api/v1/rates', $quote, $rate];
        yield 'createShipment' => [
            fn () => Vastorg::createShipment(self::BOOKING, self::IDEMPOTENCY_KEY),
            'POST', '/api/v1/shipments', self::SHIPMENT, self::BOOKING, 201, self::IDEMPOTENCY_KEY,
        ];

        $filters = ['limit' => 1, 'cursor' => 'a+b/c=', 'created_after' => '2026-12-01T10:00:00+01:00'];
        yield 'listShipments' => [
            fn () => Vastorg::listShipments($filters), 'GET',
            '/api/v1/shipments?limit=1&cursor=a%2Bb%2Fc%3D&created_after=2026-12-01T10%3A00%3A00%2B01%3A00',
            ['object' => 'list', 'data' => [self::SHIPMENT], 'has_more' => true, 'next_cursor' => 'next+cursor'],
        ];
        yield 'getShipment' => [fn () => Vastorg::getShipment(self::ID), 'GET', self::PATH, self::SHIPMENT];
        yield 'getShipmentDocuments' => [
            fn () => Vastorg::getShipmentDocuments(self::ID), 'GET', self::PATH.'/documents',
            [
                'object' => 'documents', 'shipment_id' => self::ID, 'expires_at' => '2026-12-16T11:05:00Z',
                'label' => 'https://example.com/label?token=a%2Bb', 'commercial_invoice' => null,
                'packing_list' => 'https://example.com/packing-list?token=c%2Bd',
            ],
        ];

        $reason = ['reason' => 'Order withdrawn'];
        yield 'cancelShipment pending review' => [
            fn () => Vastorg::cancelShipment(self::ID, $reason), 'POST', self::PATH.'/cancel',
            ['cancellation' => ['requested' => 'cancel', 'requested_at' => '2026-12-16T10:10:00Z']] + self::SHIPMENT,
            $reason, 202,
        ];
        yield 'cancelShipment approved without a reason' => [
            fn () => Vastorg::cancelShipment(self::ID), 'POST', self::PATH.'/cancel',
            ['status' => 'voided', 'documents_ready' => false] + self::SHIPMENT, [], 202,
        ];

        yield 'getPickupAvailability' => [
            fn () => Vastorg::getPickupAvailability(['carrier' => 'dhl', 'postal_code' => '51200']),
            'GET', '/api/v1/pickup-availability?carrier=dhl&postal_code=51200',
            [
                'object' => 'pickup_availability', 'carrier' => 'dhl', 'dates' => ['2026-12-17', '2026-12-18'],
                'courier_window' => ['opens' => '09:00', 'closes' => '18:00', 'min_overlap_minutes' => 120],
                'slots' => [],
            ],
        ];
        $window = ['date' => '2026-12-17', 'ready_time' => '10:00', 'close_time' => '15:00'];
        $moved = ['date' => '2026-12-18'] + $window;
        $scheduled = ['type' => 'collection', 'status' => 'scheduled', 'confirmation' => 'DHL-123'];
        yield 'bookPickup' => [
            fn () => Vastorg::bookPickup(self::ID, $window), 'POST', self::PATH.'/pickup',
            ['pickup' => $window + $scheduled] + self::SHIPMENT, $window,
        ];
        yield 'movePickup' => [
            fn () => Vastorg::movePickup(self::ID, $moved), 'PUT', self::PATH.'/pickup',
            ['pickup' => $moved + $scheduled] + self::SHIPMENT, $moved,
        ];
        yield 'cancelPickup without a booked collection' => [
            fn () => Vastorg::cancelPickup(self::ID), 'DELETE', self::PATH.'/pickup', self::SHIPMENT,
        ];
        yield 'cancelPickup keeps the shipment booked' => [
            fn () => Vastorg::cancelPickup(self::ID), 'DELETE', self::PATH.'/pickup',
            ['pickup' => ['status' => 'cancelled'] + $moved + $scheduled] + self::SHIPMENT,
        ];
    }

    #[DataProvider('operations')]
    public function test_operation_round_trip(
        callable $call,
        string $method,
        string $target,
        array $response,
        ?array $body = null,
        int $status = 200,
        ?string $key = null,
    ): void {
        $fake = Vastorg::fake()->respond($response, $status);
        self::assertSame($response, $call());
        $fake->assertSentCount(1);
        $fake->assertSent($method, explode('?', $target)[0], static function (RequestInterface $r) use ($target, $body, $key): bool {
            self::assertSame('https://www.vastorg.com'.$target, (string) $r->getUri());
            self::assertSame('Bearer vst_test_fake', $r->getHeaderLine('Authorization'));
            self::assertSame($key === null ? [] : [$key], $r->getHeader('Idempotency-Key'));

            if ($body === null) {
                self::assertSame('', (string) $r->getBody());
            } else {
                self::assertSame('application/json', $r->getHeaderLine('Content-Type'));
                self::assertSame($body, json_decode((string) $r->getBody(), true, flags: JSON_THROW_ON_ERROR));
                if ($body === []) {
                    self::assertSame('{}', (string) $r->getBody());
                }
            }

            return true;
        });
    }

    public function test_booking_metadata_preserves_the_original_shipment_on_replay(): void
    {
        $fake = Vastorg::fake()->respond(self::SHIPMENT, 201, ['Idempotent-Replayed' => 'true', 'Location' => self::PATH]);
        $result = Vastorg::createShipmentWithMetadata(self::BOOKING, self::IDEMPOTENCY_KEY);

        self::assertSame(self::SHIPMENT, $result->data);
        self::assertSame(201, $result->status);
        self::assertTrue($result->replayed);
        self::assertSame(self::PATH, $result->location);
        $fake->assertSent('POST', '/api/v1/shipments', static fn (RequestInterface $r): bool =>
            $r->getHeaderLine('Idempotency-Key') === self::IDEMPOTENCY_KEY
            && json_decode((string) $r->getBody(), true) === self::BOOKING
        );
    }

    public function test_invalid_booking_key_is_rejected_locally(): void
    {
        $fake = Vastorg::fake();
        $this->expectException(InvalidArgumentException::class);
        try {
            Vastorg::createShipment(self::BOOKING, '');
        } finally {
            $fake->assertNothingSent();
        }
    }

    public function test_booking_failure_preserves_the_shipment_id_without_retrying(): void
    {
        $fake = Vastorg::fake()->respond(['error' => [
            'code' => 'fulfilment_error', 'message' => 'Label pending.', 'details' => ['shipment_id' => self::ID],
        ]], 500);

        try {
            Vastorg::createShipment(self::BOOKING, self::IDEMPOTENCY_KEY);
            self::fail('Expected the SDK exception.');
        } catch (ApiException $error) {
            self::assertSame('fulfilment_error', $error->errorCode);
            self::assertSame(self::ID, $error->shipmentId);
        }

        $fake->assertSentCount(1);
    }
}
