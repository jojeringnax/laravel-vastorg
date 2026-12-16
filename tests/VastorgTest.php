<?php

declare(strict_types=1);

namespace Jojeringnax\VastorgLaravel\Tests;

use Jojeringnax\Vastorg\Client;
use Jojeringnax\Vastorg\Exception\ApiException;
use Jojeringnax\VastorgLaravel\Facades\Vastorg;
use Jojeringnax\VastorgLaravel\VastorgServiceProvider;
use LogicException;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\AssertionFailedError;
use Psr\Http\Message\RequestInterface;
use UnexpectedValueException;

final class VastorgTest extends TestCase
{
    private const PAGE = ['object' => 'list', 'data' => [], 'has_more' => false, 'next_cursor' => null];

    protected function getPackageProviders($app): array
    {
        return $this->discovery()['providers'];
    }

    protected function getPackageAliases($app): array
    {
        return $this->discovery()['aliases'];
    }

    private function discovery(): array
    {
        $manifest = file_get_contents(__DIR__.'/../composer.json');

        return json_decode($manifest, true, flags: JSON_THROW_ON_ERROR)['extra']['laravel'];
    }

    public function test_the_discovered_facade_and_injected_client_share_one_binding(): void
    {
        self::assertArrayHasKey('api_key', config('vastorg'));
        config(['vastorg.api_key' => 'vst_test_example']);

        $resolved = $this->app->call(static fn (Client $client): Client => $client);
        self::assertSame($resolved, $this->app->make(Client::class));
        self::assertSame($resolved, \Vastorg::getFacadeRoot());
    }

    public function test_api_key_is_only_required_when_resolving_the_sdk(): void
    {
        config(['vastorg.api_key' => ' ']);

        self::assertFalse($this->app->resolved(Client::class));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('VASTORG_API_KEY');
        $this->app->make(Client::class);
    }

    public function test_configuration_is_publishable(): void
    {
        $paths = VastorgServiceProvider::pathsToPublish(VastorgServiceProvider::class, 'vastorg-config');

        self::assertCount(1, $paths);
        self::assertSame(config_path('vastorg.php'), current($paths));
        self::assertSame(realpath(__DIR__.'/../config/vastorg.php'), realpath(key($paths)));
    }

    public function test_fake_uses_sdk_for_injected_and_facade_requests_without_credentials(): void
    {
        config(['vastorg.api_key' => null]);
        $fake = Vastorg::fake()->respond(self::PAGE);
        $fake->assertNothingSent();

        $client = $this->app->make(Client::class);
        self::assertSame(Vastorg::getFacadeRoot(), $client);
        self::assertSame(self::PAGE, $client->shipments()->list(['limit' => 5]));
        $fake->assertSent('GET', '/api/v1/shipments', static fn (RequestInterface $r): bool =>
            $r->getUri()->getQuery() === 'limit=5'
            && $r->getHeaderLine('Authorization') === 'Bearer vst_test_fake'
        );
        $fake->assertSentCount(1);
        $fake->assertNoPendingResponses();
    }

    public function test_fake_replaces_already_resolved_binding_and_never_uses_its_key(): void
    {
        config(['vastorg.api_key' => 'vst_test_ignored']);
        $old = Vastorg::getFacadeRoot();
        $fake = Vastorg::fake()->respond(self::PAGE);

        self::assertNotSame($old, $this->app->make(Client::class));
        Vastorg::shipments()->list();
        $fake->assertSent('GET', '/api/v1/shipments', static fn (RequestInterface $r): bool =>
            $r->getHeaderLine('Authorization') === 'Bearer vst_test_fake'
        );
    }

    public function test_fake_replies_in_order_and_preserves_the_sdk_error(): void
    {
        $fake = Vastorg::fake()
            ->respond(['error' => ['code' => 'rate_limited', 'message' => 'Try later.']], 429, ['Retry-After' => '60'])
            ->respond(self::PAGE);

        try {
            Vastorg::shipments()->list();
            self::fail('Expected an SDK exception.');
        } catch (ApiException $error) {
            self::assertSame(429, $error->status);
            self::assertSame('rate_limited', $error->errorCode);
            self::assertSame(60, $error->retryAfter);
        }

        self::assertSame(self::PAGE, Vastorg::shipments()->list());
        $fake->assertSentCount(2);
        $fake->assertNoPendingResponses();
    }

    public function test_fake_exposes_the_serialized_body_and_idempotency_key(): void
    {
        $fake = Vastorg::fake()->respond(['error' => ['code' => 'invalid_request', 'message' => 'Incomplete.']], 400);

        try {
            Vastorg::shipments()->book(['insurance' => true], 'booking-123');
            self::fail('Expected a rejection.');
        } catch (ApiException $error) {
            self::assertSame('invalid_request', $error->errorCode);
        }

        $fake->assertSent('POST', '/api/v1/shipments', static fn (RequestInterface $r): bool =>
            $r->getHeaderLine('Idempotency-Key') === 'booking-123'
            && json_decode((string) $r->getBody(), true) === ['insurance' => true]
        );
    }

    public function test_a_missing_fake_response_never_falls_through_to_http(): void
    {
        Vastorg::fake();
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('No fake response queued for Vastorg GET /api/v1/shipments');
        Vastorg::shipments()->list();
    }

    public function test_request_matching_checks_the_predicate(): void
    {
        $fake = Vastorg::fake()->respond(self::PAGE);
        Vastorg::shipments()->list();

        $this->expectException(AssertionFailedError::class);
        $fake->assertSent('GET', '/api/v1/shipments', static fn (): bool => false);
    }

    public function test_unused_queued_responses_are_detected(): void
    {
        $fake = Vastorg::fake()->respond(self::PAGE);
        $this->expectException(AssertionFailedError::class);
        $fake->assertNoPendingResponses();
    }
}
