<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        // PHPUnit changes these per test in $_ENV, while Laravel checks $_SERVER first.
        unset($_SERVER['APP_ENV'], $_SERVER['APP_DEBUG']);

        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $app->useEnvironmentPath(__DIR__);

        $this->traitsUsedByTest = class_uses_recursive(static::class);

        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $config = $app->make('config');
            $sqlite = $config->get('database.connections.sqlite');

            if ($app->configurationIsCached() || $config->get('database.default') !== 'sqlite'
                || ($sqlite['driver'] ?? null) !== 'sqlite' || ($sqlite['database'] ?? null) !== ':memory:'
                || filled($sqlite['url'] ?? null)) {
                throw new LogicException('Foundation tests require uncached configuration and SQLite in memory.');
            }

            $config->set([
                'database.connections' => ['sqlite' => $sqlite],
                'app.key' => getenv('AUN_HUB_TEST_KEY') ?: 'base64:'.base64_encode(Encrypter::generateKey($config->get('app.cipher'))),
                'app.previous_keys' => [],
            ]);
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake(syncWithCarbon: true);
        Exceptions::fake();
    }
}
