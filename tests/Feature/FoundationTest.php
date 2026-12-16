<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[WithEnvironmentVariable('APP_NAME', null)]
    #[WithEnvironmentVariable('APP_LOCALE', null)]
    #[WithEnvironmentVariable('APP_TIMEZONE', null)]
    public function test_application_boots_with_aun_hub_defaults_and_serves_its_health_route(): void
    {
        $this->withoutVite();

        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('id', $this->app->getLocale());
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());

        $this->get(route('home'))->assertOk()->assertSee('<title>AUN Hub</title>', false);
        $this->get('/up')->assertOk();
    }

    public function test_foundation_migrations_run_against_in_memory_sqlite(): void
    {
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $user = User::factory()->create();

        $this->assertModelExists($user);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'password' => null]);
        $tables = Schema::getTableListing(schemaQualified: false);
        foreach (['users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'] as $table) {
            $this->assertContains($table, $tables);
        }
    }

    public function test_foundation_uses_isolated_service_drivers(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('null', config('logging.default'));
    }

    public function test_foundation_blocks_unfaked_outbound_http(): void
    {
        $this->expectException(StrayRequestException::class);

        Http::get('https://example.test');
    }

    #[WithEnvironmentVariable('APP_ENV', 'production')]
    #[WithEnvironmentVariable('APP_DEBUG', 'true')]
    #[WithEnvironmentVariable('BOOST_ENABLED', 'true')]
    #[WithEnvironmentVariable('BOOST_BROWSER_LOGS_WATCHER', 'true')]
    #[WithEnvironmentVariable('SESSION_SECURE_COOKIE', 'false')]
    #[WithEnvironmentVariable('SESSION_HTTP_ONLY', 'false')]
    #[WithEnvironmentVariable('SESSION_SAME_SITE', 'none')]
    public function test_production_disables_debug_tools_and_enforces_secure_session_cookies(): void
    {
        $this->withoutVite();

        $this->assertTrue($this->app->isProduction());
        $this->assertFalse(config('app.debug'));
        $this->assertFalse(Route::has('boost.browser-logs'));

        $response = $this->get(route('home'))->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), decrypt: false);

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    #[WithEnvironmentVariable('APP_ENV', 'production')]
    public function test_web_forms_require_a_valid_csrf_token(): void
    {
        Route::middleware('web')->post('/csrf-test', fn () => response()->noContent());

        $this->post('/csrf-test')->assertStatus(419)->assertSeeText('Sesi berakhir');
        $this->withSession(['_token' => 'csrf-test-token'])
            ->post('/csrf-test', ['_token' => 'csrf-test-token'])
            ->assertNoContent();
    }
}
