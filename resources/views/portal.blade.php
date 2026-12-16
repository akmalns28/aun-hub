@php($user = auth('web')->user())

<x-layouts.employee title="Portal karyawan" :navigation="[]">
    <x-ui.page-header title="Portal karyawan" />

    @can('viewProfile', $user)
        <div class="page-body">
            <div class="container-xl">
                <x-ui.card title="Profil">
                    <div class="fw-semibold">{{ $user->name }}</div>
                    @if ($user->email)
                        <div class="text-secondary">{{ $user->email }}</div>
                    @endif
                </x-ui.card>
            </div>
        </div>
    @endcan
</x-layouts.employee>
