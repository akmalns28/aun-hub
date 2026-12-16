@props([
    'name',
    'department',
    'description',
    'icon' => 'apps',
    'visibility' => 'private',
    'requiresAuth' => true,
    'availability' => 'online',
    'openUrl' => null,
    'detailRoute' => null,
    'detailParameters' => [],
    'detailModal' => null,
    'favorite' => false,
    'previewFavorite' => false,
])

@php
    $public = $visibility === 'public';
    [$status, $statusColor] = match ($availability) {
        'online' => ['Online', 'green'],
        'maintenance' => ['Maintenance', 'yellow'],
        'offline' => ['Offline', 'red'],
        default => ['Status tidak diketahui', 'secondary'],
    };
    $safeOpen = is_string($openUrl) && \Illuminate\Support\Facades\Validator::make(
        ['url' => $openUrl],
        ['url' => ['required', 'url:http,https']],
    )->passes();
@endphp

<article {{ $attributes->class(['card', 'h-100', 'aun-application-card']) }}>
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
            <span class="avatar avatar-lg bg-primary-lt">
                <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
            </span>
            @isset($favoriteAction)
                {{ $favoriteAction }}
            @else
                <x-ui.button variant="outline-secondary" class="btn-icon"
                    aria-label="Favorit {{ $name }}" :aria-pressed="$favorite ? 'true' : 'false'"
                    :disabled="! $previewFavorite" :data-preview-favorite="$previewFavorite ? 'true' : null">
                    <i @class(['ti', $favorite ? 'ti-star-filled' : 'ti-star']) aria-hidden="true"></i>
                </x-ui.button>
            @endisset
        </div>
        <h3 class="h3 mb-1">{{ $name }}</h3>
        <p class="text-secondary small mb-2">{{ $department }}</p>
        <p class="mb-3">{{ $description }}</p>
        <div class="d-flex flex-wrap gap-2">
            <x-ui.badge :color="$public ? 'blue' : 'secondary'">{{ $public ? 'Public' : 'Private' }}</x-ui.badge>
            <x-ui.badge color="purple">{{ $requiresAuth ? 'Perlu login' : 'Tanpa login' }}</x-ui.badge>
            <x-ui.badge :color="$statusColor">{{ $status }}</x-ui.badge>
        </div>
        {{ $slot }}
    </div>
    <div class="card-footer d-flex flex-wrap gap-2">
        @if ($detailRoute && Route::has($detailRoute))
            <a class="btn btn-outline-secondary" href="{{ route($detailRoute, $detailParameters) }}">Detail</a>
        @elseif ($detailModal)
            <x-ui.button variant="outline-secondary" data-bs-toggle="modal" :data-bs-target="'#'.$detailModal">Detail</x-ui.button>
        @else
            <x-ui.button variant="outline-secondary" disabled>Detail</x-ui.button>
        @endif

        @if ($safeOpen)
            <a class="btn btn-primary" href="{{ $openUrl }}" target="_blank" rel="noopener noreferrer">
                <i class="ti ti-external-link" aria-hidden="true"></i> Open Application
            </a>
        @else
            <x-ui.button icon="external-link" disabled>Open Application</x-ui.button>
        @endif
    </div>
</article>
