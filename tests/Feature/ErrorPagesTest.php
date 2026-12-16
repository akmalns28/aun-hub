<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public static function errors(): array
    {
        return [
            'forbidden' => [403, 'Akses ditolak'],
            'missing' => [404, 'Halaman tidak ditemukan'],
            'expired' => [419, 'Sesi berakhir'],
            'server error' => [500, 'Terjadi kesalahan'],
            'maintenance' => [503, 'Dalam pemeliharaan'],
        ];
    }

    #[DataProvider('errors')]
    public function test_custom_error_page_preserves_status_without_exception_details_or_assets(int $status, string $title): void
    {
        config(['app.debug' => false]);
        Vite::useHotFile(public_path('missing-error-hot'))->useBuildDirectory('missing-error-build');
        Route::get('/error-page-test', function () use ($status): never {
            if ($status === 500) {
                throw new RuntimeException('sprint-1f-private-diagnostic');
            }

            abort($status, 'sprint-1f-private-diagnostic');
        });

        $response = $this->get('/error-page-test');

        $response->assertStatus($status)
            ->assertSeeText($title)
            ->assertSeeText('Kembali ke beranda')
            ->assertDontSee('csrf-token')
            ->assertDontSee('sprint-1f-private-diagnostic')
            ->assertDontSee('missing-error-build');
    }
}
