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
            ->assertSee('aun-hub-theme', false)
            ->assertSeeText('PT Ari Utsaha Nusantara')
            ->assertDontSee('aun-theme-toggle', false)
            ->assertDontSee('name="theme"', false);
    }

    #[WithEnvironmentVariable('APP_VERSION', null)]
    #[WithEnvironmentVariable('APP_SUPPORT_EMAIL', null)]
    public function test_public_footer_shows_the_default_version_and_plain_contact_with_no_support_email(): void
    {
        $this->withoutVite();
        $this->travelTo(now()->setYear(2034));

        $this->get('/')->assertOk()
            ->assertSeeText('© 2034 PT Ari Utsaha Nusantara. All rights reserved.')
            ->assertSeeText('v0.2.0')
            ->assertSee('<span>Contact Us</span>', false)
            ->assertDontSee('href="mailto:', false);
    }

    #[WithEnvironmentVariable('APP_VERSION', '1.4.2')]
    #[WithEnvironmentVariable('APP_SUPPORT_EMAIL', 'team+portal@example.test')]
    public function test_public_footer_shows_the_configured_version_and_contact_link(): void
    {
        $this->withoutVite();

        $this->get('/')->assertOk()
            ->assertSeeText('v1.4.2')
            ->assertSee('href="mailto:team%2Bportal@example.test">Contact Us</a>', false);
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
