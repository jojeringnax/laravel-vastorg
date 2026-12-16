<?php

declare(strict_types=1);

namespace Jojeringnax\VastorgLaravel\Facades;

use Illuminate\Support\Facades\Facade;
use Jojeringnax\Vastorg\Client;
use Jojeringnax\Vastorg\Resources\Pickups;
use Jojeringnax\Vastorg\Resources\Rates;
use Jojeringnax\Vastorg\Resources\Shipments;
use Jojeringnax\VastorgLaravel\Testing\VastorgFake;

/**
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

    /** Install before resolving any service that captures the client. */
    public static function fake(): VastorgFake
    {
        $fake = new VastorgFake();
        static::swap(new Client('vst_test_fake', $fake));

        return $fake;
    }
}
