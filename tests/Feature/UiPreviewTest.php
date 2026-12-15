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

        $response->assertOk()->assertViewIs('preview');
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
}
