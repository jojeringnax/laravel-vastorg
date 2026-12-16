<?php

declare(strict_types=1);

namespace Jojeringnax\VastorgLaravel\Testing;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use UnexpectedValueException;

/** An offline PSR-18 transport. Requests still pass through the SDK's real serializer and parser. */
final class VastorgFake implements ClientInterface
{
    /** @var list<ResponseInterface> */
    private array $responses = [];

    /** @var list<RequestInterface> */
    private array $requests = [];

    /**
     * Queue a JSON response for the next SDK request.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    public function respond(array $body, int $status = 200, array $headers = []): self
    {
        $this->responses[] = new Response(
            $status,
            $headers + ['Content-Type' => 'application/json'],
            json_encode($body, JSON_THROW_ON_ERROR),
        );

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return array_shift($this->responses) ?? throw new UnexpectedValueException(sprintf(
            'No fake response queued for Vastorg %s %s.',
            $request->getMethod(),
            $request->getUri()->getPath(),
        ));
    }

    /** @param (callable(RequestInterface): bool)|null $predicate */
    public function assertSent(string $method, string $path, ?callable $predicate = null): void
    {
        $matched = false;
        foreach ($this->requests as $request) {
            if ($request->getMethod() !== strtoupper($method) || $request->getUri()->getPath() !== $path) {
                continue;
            }

            if ($predicate === null || $predicate($request)) {
                $matched = true;
                break;
            }
        }

        Assert::assertTrue($matched, "No matching Vastorg request for {$method} {$path}.");
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertSame($count, count($this->requests), 'Unexpected number of Vastorg requests.');
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    public function assertNoPendingResponses(): void
    {
        Assert::assertSame(0, count($this->responses), 'Unused Vastorg responses remain queued.');
    }
}
