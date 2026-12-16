<?php

declare(strict_types=1);

namespace Jojeringnax\VastorgLaravel\Facades;

use Illuminate\Support\Facades\Facade;
use Jojeringnax\Vastorg\ApiResponse;
use Jojeringnax\Vastorg\Client;
use Jojeringnax\Vastorg\Resources\Pickups;
use Jojeringnax\Vastorg\Resources\Rates;
use Jojeringnax\Vastorg\Resources\Shipments;
use Jojeringnax\Vastorg\Schema;
use Jojeringnax\VastorgLaravel\Testing\VastorgFake;

/**
 * @phpstan-import-type RateRequest from Schema
 * @phpstan-import-type Quote from Schema
 * @phpstan-import-type ShipmentRequest from Schema
 * @phpstan-import-type Shipment from Schema
 * @phpstan-import-type ShipmentFilters from Schema
 * @phpstan-import-type ShipmentList from Schema
 * @phpstan-import-type Documents from Schema
 * @phpstan-import-type CancelRequest from Schema
 * @phpstan-import-type PickupQuery from Schema
 * @phpstan-import-type PickupAvailability from Schema
 * @phpstan-import-type PickupWindow from Schema
 *
 * @method static Rates rates()
 * @method static Shipments shipments()
 * @method static Pickups pickups()
 *
 * @see Client
 */
final class Vastorg extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }

    /**
     * @param RateRequest $request
     * @return Quote
     */
    public static function createQuote(array $request): array
    {
        return static::rates()->quote($request);
    }

    /**
     * Reuse the same API key, request and idempotency key when retrying a booking.
     *
     * @param ShipmentRequest $request
     * @return Shipment
     */
    public static function createShipment(array $request, string $idempotencyKey): array
    {
        return static::shipments()->book($request, $idempotencyKey);
    }

    /**
     * Book once and include the HTTP status, replay flag and Location header.
     *
     * @param ShipmentRequest $request
     * @return ApiResponse<Shipment>
     */
    public static function createShipmentWithMetadata(array $request, string $idempotencyKey): ApiResponse
    {
        return static::shipments()->bookWithMetadata($request, $idempotencyKey);
    }

    /**
     * @param ShipmentFilters $filters
     * @return ShipmentList
     */
    public static function listShipments(array $filters = []): array
    {
        return static::shipments()->list($filters);
    }

    /** @return Shipment */
    public static function getShipment(string $id): array
    {
        return static::shipments()->get($id);
    }

    /**
     * Return the signed PDF links once the shipment has documents ready.
     *
     * @return Documents
     */
    public static function getShipmentDocuments(string $id): array
    {
        return static::shipments()->documents($id);
    }

    /**
     * Request cancellation. Check the returned status for confirmation.
     *
     * @param CancelRequest $request
     * @return Shipment
     */
    public static function cancelShipment(string $id, array $request = []): array
    {
        return static::shipments()->requestCancellation($id, $request);
    }

    /**
     * @param PickupQuery $query
     * @return PickupAvailability
     */
    public static function getPickupAvailability(array $query): array
    {
        return static::pickups()->availability($query);
    }

    /**
     * @param PickupWindow $window
     * @return Shipment
     */
    public static function bookPickup(string $id, array $window): array
    {
        return static::pickups()->book($id, $window);
    }

    /**
     * @param PickupWindow $window
     * @return Shipment
     */
    public static function movePickup(string $id, array $window): array
    {
        return static::pickups()->move($id, $window);
    }

    /**
     * Cancel the collection without changing the shipment status.
     *
     * @return Shipment
     */
    public static function cancelPickup(string $id): array
    {
        return static::pickups()->cancel($id);
    }

    /** Install before resolving any service that captures the client. */
    public static function fake(): VastorgFake
    {
        $fake = new VastorgFake();
        static::swap(new Client('vst_test_fake', $fake));

        return $fake;
    }
}
