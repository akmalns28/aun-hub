<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BladeComponentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_form_controls_restore_old_input_and_associate_labels_and_errors(): void
    {
        Route::middleware('web')->post('/component-test', fn () => redirect('/component-test')->withInput()->withErrors([
            'app.name' => 'Nama <contoh> sudah digunakan.',
            'divisions.0' => 'Divisi tidak tersedia.',
        ], 'applications'));
        Route::middleware('web')->get('/component-test', fn () => Blade::render(<<<'BLADE'
            <x-form.input name="app[name]" label="Nama aplikasi" value="Nilai awal" error-bag="applications"
                aria-describedby="hint-from-caller" required />
            <x-form.input name="app[name]" label="Salinan nama" />
            <x-form.select name="visibility" label="Visibilitas" :options="['public' => 'Public', 'private' => 'Private']" />
            <x-form.multiple-select name="divisions" label="Divisi" :options="['one' => 'Satu', 'two' => 'Dua']"
                :value="['one']" error-bag="applications" />
            <x-form.checkbox name="required_login" label="Perlu login" checked />
            BLADE));
        $response = $this->followingRedirects()->post('/component-test', [
            'app' => ['name' => '<Arsip>'],
            'divisions' => ['two'],
            'visibility' => 'private',
            'required_login' => '0',
        ]);

        $response->assertOk()
            ->assertSee('value="&lt;Arsip&gt;"', false)
            ->assertSee('Nama <contoh> sudah digunakan.')
            ->assertDontSee('Nama <contoh> sudah digunakan.', false)
            ->assertSee('Divisi tidak tersedia.')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('hint-from-caller', false)
            ->assertSee('name="divisions[]"', false)
            ->assertSee('value="private" selected', false)
            ->assertSee('value="two" selected', false)
            ->assertDontSee('value="one" selected', false)
            ->assertDontSee('checked', false);

        preg_match_all('/<label[^>]+for="([^"]+)"/', $response->getContent(), $labels);
        $this->assertCount(5, array_unique($labels[1]));
        foreach ($labels[1] as $id) {
            $response->assertSee('id="'.$id.'"', false);
        }
    }

    public function test_application_card_escapes_labels_and_disables_an_unsafe_open_url(): void
    {
        $card = $this->blade(<<<'BLADE'
            <x-portal.application-card :name="$name" :department="$department" :description="$description"
                :open-url="$url" data-card="application">
                <span class="card-custom">Konten tambahan</span>
            </x-portal.application-card>
            BLADE, [
            'name' => '<Atlas>',
            'department' => '<Nusa>',
            'description' => '<Layanan>',
            'url' => 'javascript:example()',
        ]);

        $card->assertSee('<Atlas>')
            ->assertSee('<Nusa>')
            ->assertSee('<Layanan>')
            ->assertDontSee('<Atlas>', false)
            ->assertDontSee('<Nusa>', false)
            ->assertDontSee('<Layanan>', false)
            ->assertDontSee('javascript:', false)
            ->assertSee('disabled="disabled"', false)
            ->assertSee('data-card="application"', false)
            ->assertSee('<span class="card-custom">Konten tambahan</span>', false);
    }

    public function test_application_card_links_a_valid_http_url(): void
    {
        $card = $this->blade(<<<'BLADE'
            <x-portal.application-card name="Atlas" department="Nusa" description="Pemetaan"
                :open-url="$url" />
            BLADE, ['url' => 'https://atlas.example.test/catalog?page=2&type=map']);

        $card->assertSee('href="https://atlas.example.test/catalog?page=2&amp;type=map"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function test_admin_navigation_filters_items_and_hides_empty_groups(): void
    {
        $view = $this->blade(<<<'BLADE'
            <x-layouts.admin-nav :navigation="config('navigation.admin')" :can-view="$canView" show-unavailable />
            BLADE, ['canView' => fn (array $item): bool => $item['permission'] === 'divisions.view']);

        $view->assertSee('Organization')
            ->assertSee('Divisions')
            ->assertDontSee('Departments')
            ->assertDontSee('Application Management');
    }

    public function test_admin_navigation_requires_permission_and_an_existing_route(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::create(['name' => 'admin.access']));

        $this->actingAs($user, 'web')->blade(<<<'BLADE'
            <x-layouts.admin-nav :navigation="$navigation" />
            BLADE, ['navigation' => [
            ['label' => 'Dashboard group', 'icon' => 'dashboard', 'items' => [
                ['label' => 'Allowed dashboard', 'route' => 'admin.dashboard', 'permission' => 'admin.access'],
                ['label' => 'Unavailable module', 'route' => 'admin.unavailable', 'permission' => 'admin.access'],
            ]],
            ['label' => 'Settings group', 'icon' => 'settings', 'items' => [
                ['label' => 'Restricted settings', 'route' => 'settings', 'permission' => 'settings.manage'],
            ]],
        ]])->assertSee('Allowed dashboard')
            ->assertDontSee('Unavailable module')
            ->assertDontSee('Settings group')
            ->assertDontSee('Restricted settings');
    }
}
