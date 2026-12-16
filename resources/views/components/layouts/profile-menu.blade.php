@props(['identity'])

<div {{ $attributes->class(['dropdown']) }}>
    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="dropdown" aria-expanded="false"
        aria-label="Profil {{ $identity['name'] }}">
        <i class="ti ti-user me-sm-1" aria-hidden="true"></i>
        <span class="d-none d-sm-inline">{{ $identity['name'] }}</span>
        <i class="ti ti-chevron-down ms-sm-1" aria-hidden="true"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-end aun-profile-menu">
        <div class="px-3 py-2">
            <div class="fw-semibold">{{ $identity['name'] }}</div>
            @foreach (['email', 'department', 'division'] as $field)
                @if (filled($identity[$field] ?? null))
                    <div class="text-secondary">{{ $identity[$field] }}</div>
                @endif
            @endforeach
        </div>
        @if (isset($identity['department'], $identity['division']))
            <div class="dropdown-divider"></div>
            <button type="button" class="dropdown-item" disabled>Profile</button>
            <button type="button" class="dropdown-item" disabled>Logout</button>
        @endif
        @if ($identity['can_logout'] ?? false)
            <div class="dropdown-divider"></div>
            @can('admin.access')
                <a @class(['dropdown-item', 'active' => request()->routeIs('admin.dashboard')]) href="{{ route('admin.dashboard') }}"
                    @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                    <i class="ti ti-dashboard me-2" aria-hidden="true"></i> Administration
                </a>
            @endcan
            @can('settings.manage')
                <a @class(['dropdown-item', 'active' => request()->routeIs('settings')]) href="{{ route('settings') }}"
                    @if (request()->routeIs('settings')) aria-current="page" @endif>
                    <i class="ti ti-settings me-2" aria-hidden="true"></i> Settings
                </a>
            @endcan
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="dropdown-item">
                    <i class="ti ti-logout me-2" aria-hidden="true"></i> Keluar
                </button>
            </form>
        @endif
    </div>
</div>
