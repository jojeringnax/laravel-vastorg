<?php

declare(strict_types=1);

namespace Jojeringnax\VastorgLaravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Jojeringnax\Vastorg\Client;
use LogicException;

final class VastorgServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__.'/../config/vastorg.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'vastorg');

        $this->app->singleton(Client::class, static function (Application $app): Client {
            /** @var Repository $config */
            $config = $app->make(Repository::class);
            $key = $config->get('vastorg.api_key');

            if (!is_string($key) || trim($key) === '') {
                throw new LogicException('Set VASTORG_API_KEY before resolving the Vastorg client.');
            }

            return new Client($key);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                self::CONFIG => $this->app->configPath('vastorg.php'),
            ], 'vastorg-config');
        }
    }
}
