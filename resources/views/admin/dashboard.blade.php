@php($user = auth('web')->user())

<x-layouts.admin title="Dashboard administrasi" home-route="admin.dashboard"
    :identity="['name' => $user->name, 'email' => $user->email, 'can_logout' => true]">
    @can('portal.access')
        <x-slot:actions>
            <a class="btn btn-outline-secondary" href="{{ route('portal') }}">Portal karyawan</a>
        </x-slot:actions>
    @endcan

    <x-ui.card title="Akun Anda">
        <div class="fw-semibold">{{ $user->name }}</div>
        @if ($user->email)
            <div class="text-secondary">{{ $user->email }}</div>
        @endif
    </x-ui.card>
</x-layouts.admin>
