<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Tests\TestCase;

class UiPreviewTest extends TestCase
{
    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_preview_renders_in_local_environment(): void
    {
        $this->withoutVite();

        $response = $this->get('/ui-preview');

        $response->assertOk()->assertViewIs('preview')
            ->assertSee('data-toast="success"', false)
            ->assertSee('data-alert="success"', false)
            ->assertSee('data-confirm="delete"', false)
            ->assertSee('data-ui-table', false)
            ->assertSee('data-validate data-preview-submit', false)
            ->assertSee('name="department" required', false)
            ->assertSee('name="divisions[]" multiple required', false)
            ->assertSee('data-preview-submit-button disabled', false);
    }

    #[WithEnvironmentVariable('APP_ENV', 'production')]
    public function test_preview_is_unavailable_in_production(): void
    {
        $response = $this->get('/ui-preview');

        $response->assertNotFound();
        $this->assertFalse(Route::has('ui.preview'));
    }

    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_preview_returns_not_found_if_a_local_route_is_available_in_production(): void
    {
        $this->assertTrue(Route::has('ui.preview'));
        $this->app->instance('env', 'production');

        $response = $this->get('/ui-preview');

        $response->assertNotFound();
    }

    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_compiled_local_preview_routes_return_not_found_in_production(): void
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes();

        foreach ($routes as $route) {
            $route->prepareForSerialization();
        }

        $router->setCompiledRoutes($routes->compile());
        $this->app->instance('env', 'production');

        foreach (['ui.preview', 'ui.preview.public', 'ui.preview.portal', 'ui.preview.admin'] as $name) {
            $this->assertTrue(Route::has($name));
            $this->get(route($name))->assertNotFound();
        }
    }
}
