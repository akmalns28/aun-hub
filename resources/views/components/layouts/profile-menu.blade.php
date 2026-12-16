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
            <div class="text-secondary">{{ $identity['department'] }}</div>
            <div class="text-secondary">{{ $identity['division'] }}</div>
        </div>
        <div class="dropdown-divider"></div>
        <button type="button" class="dropdown-item" disabled>Profile</button>
        <button type="button" class="dropdown-item" disabled>Logout</button>
    </div>
</div>
