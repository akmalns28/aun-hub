<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Tests\TestCase;

class UiLayoutTest extends TestCase
{
    public static function layouts(): array
    {
        return [
            'public' => ['public', 'Katalog aplikasi'],
            'employee' => ['portal', 'Portal karyawan'],
            'administration' => ['admin', 'Dashboard'],
        ];
    }

    #[DataProvider('layouts')]
    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_local_layout_renders_with_shared_metadata(string $layout, string $title): void
    {
        $this->withoutVite();

        $response = $this->get('/ui-preview/'.$layout);

        $response->assertOk()
            ->assertViewIs('previews.'.$layout)
            ->assertSee('<title>'.$title.' | AUN Hub</title>', false)
            ->assertSee('name="csrf-token"', false)
            ->assertSee('data-theme-preference', false);
    }

    #[DataProvider('layouts')]
    #[WithEnvironmentVariable('APP_ENV', 'production')]
    public function test_layout_preview_returns_not_found_in_production(string $layout, string $title): void
    {
        $response = $this->get('/ui-preview/'.$layout);

        $response->assertNotFound()->assertDontSee($title);
        $this->assertFalse(Route::has('ui.preview.'.$layout));
    }

    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_registered_layouts_return_not_found_after_environment_changes_to_production(): void
    {
        $this->app->instance('env', 'production');

        foreach (self::layouts() as [$layout]) {
            $this->get('/ui-preview/'.$layout)->assertNotFound();
        }
    }

    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_admin_dashboard_is_current_and_unimplemented_sections_are_disabled(): void
    {
        $this->withoutVite();

        $response = $this->get('/ui-preview/admin');

        $response->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertSee('Organization')
            ->assertSee('aria-disabled="true"', false)
            ->assertSee('Segera')
            ->assertSee('Rani Adikara');
    }
}
