@php
    $applications = [
        [
            'name' => 'Atlas Meridian',
            'department' => 'Departemen Nusa',
            'description' => 'Direktori lokasi layanan dan peta fasilitas.',
            'icon' => 'map-pin',
            'visibility' => 'public',
            'requiresAuth' => false,
            'availability' => 'online',
        ],
        [
            'name' => 'Katalog Lentera',
            'department' => 'Departemen Samudra',
            'description' => 'Informasi layanan dan panduan penggunaan fasilitas.',
            'icon' => 'book',
            'visibility' => 'public',
            'requiresAuth' => false,
            'availability' => 'online',
        ],
        [
            'name' => 'Jadwal Kirana',
            'department' => 'Departemen Cakrawala',
            'description' => 'Kalender kegiatan dan agenda layanan bersama.',
            'icon' => 'calendar',
            'visibility' => 'public',
            'requiresAuth' => false,
            'availability' => 'maintenance',
        ],
    ];

    if ($employeeView ?? false) {
        $applications[] = [
            'name' => 'Arsip Arunika',
            'department' => 'Departemen Cakrawala',
            'description' => 'Ruang kerja tim untuk mengelola dokumen operasional.',
            'icon' => 'files',
            'visibility' => 'private',
            'requiresAuth' => true,
            'availability' => 'online',
        ];
    }

    $departments = [
        'Departemen Nusa' => ['Layanan fasilitas dan informasi lokasi.', 'map-pin'],
        'Departemen Samudra' => ['Dukungan dan panduan bagi pengguna layanan.', 'lifebuoy'],
        'Departemen Cakrawala' => ['Koordinasi agenda dan dokumen operasional.', 'sitemap'],
    ];
@endphp

<section id="discover" aria-labelledby="discover-title">
    <h2 class="mb-3" id="discover-title">Discover</h2>
    <div class="row row-cards">
        @foreach ($applications as $application)
            @php($modalId = 'application-detail-'.$loop->iteration)
            <div class="col-md-6 col-xl-4">
                <x-portal.application-card :name="$application['name']" :department="$application['department']"
                    :description="$application['description']" :icon="$application['icon']"
                    :visibility="$application['visibility']" :requires-auth="$application['requiresAuth']"
                    :availability="$application['availability']" :detail-modal="$modalId" :preview-favorite="$employeeView ?? false" />
            </div>
        @endforeach
    </div>
</section>

@foreach ($applications as $application)
    <x-ui.modal :id="'application-detail-'.$loop->iteration" :title="$application['name']">
        <p class="mb-2">{{ $application['description'] }}</p>
        <p class="text-secondary mb-0">{{ $application['department'] }}</p>
        <x-slot:footer>
            <x-ui.button variant="outline-secondary" data-bs-dismiss="modal">Tutup</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
@endforeach

<section id="departments" class="mt-4" aria-labelledby="departments-title">
    <h2 class="mb-3" id="departments-title">Departments</h2>
    <div class="row row-cards">
        @foreach ($departments as $name => [$description, $icon])
            <div class="col-md-6 col-xl-4">
                <x-portal.department-card :name="$name" :description="$description" :icon="$icon"
                    :applications="count(array_filter($applications, fn ($application) => $application['department'] === $name))" />
            </div>
        @endforeach
    </div>
</section>
