<x-layouts.public title="Katalog aplikasi" home-route="ui.preview.public" data-ui-preview>
    <x-ui.page-header title="Katalog aplikasi" description="Temukan aplikasi kerja dan jelajahi layanan per departemen.">
        <x-slot:actions>
            <a class="btn btn-outline-secondary" href="{{ route('ui.preview') }}">Komponen UI</a>
            <a class="btn btn-outline-primary" href="{{ route('ui.preview.portal') }}">Pratinjau karyawan</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="page-body">
        <div class="container-xl">
            @include('previews.catalog')
        </div>
    </div>
</x-layouts.public>
