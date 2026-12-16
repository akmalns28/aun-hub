@php($identity = ['name' => 'Rani Adikara', 'department' => 'Departemen Cakrawala', 'division' => 'Divisi Operasi Meridian'])

<x-layouts.employee title="Portal karyawan" home-route="ui.preview.portal" :identity="$identity" data-ui-preview>
    <x-ui.page-header title="Portal karyawan" description="Akses katalog aplikasi dan layanan divisi.">
        <x-slot:actions>
            <a class="btn btn-outline-secondary" href="{{ route('ui.preview.public') }}">Portal publik</a>
            <a class="btn btn-outline-primary" href="{{ route('ui.preview.admin') }}">Administrasi</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="page-body">
        <div class="container-xl">
            @include('previews.catalog', ['employeeView' => true])

            <section id="favorites" class="mt-4">
                <x-ui.card title="Favorites">
                    <x-ui.empty-state title="Belum ada favorit tersimpan" icon="star">
                        <a class="btn btn-outline-secondary" href="#discover">Jelajahi aplikasi</a>
                    </x-ui.empty-state>
                </x-ui.card>
            </section>

            <div class="row row-cards mt-2">
                <section id="my-division" class="col-lg-6">
                    <x-ui.card title="My Division" class="h-100">
                        <div class="fw-semibold">{{ $identity['division'] }}</div>
                        <p class="text-secondary mb-0">{{ $identity['department'] }}</p>
                    </x-ui.card>
                </section>
                <section id="recently-accessed" class="col-lg-6">
                    <x-ui.card title="Recently Accessed" class="h-100">
                        <div class="d-flex align-items-center gap-2">
                            <span class="avatar avatar-sm bg-azure-lt"><i class="ti ti-files" aria-hidden="true"></i></span>
                            <span>Arsip Arunika</span>
                        </div>
                    </x-ui.card>
                </section>
            </div>
        </div>
    </div>
</x-layouts.employee>
