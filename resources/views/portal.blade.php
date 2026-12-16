<x-layouts.employee title="Portal karyawan" home-route="portal" :identity="$identity"
    :navigation="[['label' => 'Portal karyawan']]">
    <x-ui.page-header title="Portal karyawan">
        <x-slot:actions>
            <a class="btn btn-outline-secondary" href="{{ route('home') }}">Portal publik</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="page-body">
        <div class="container-xl">
            <x-ui.card title="Profil">
                <div class="fw-semibold">{{ $identity['name'] }}</div>
                @if ($identity['email'])
                    <div class="text-secondary">{{ $identity['email'] }}</div>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-layouts.employee>
