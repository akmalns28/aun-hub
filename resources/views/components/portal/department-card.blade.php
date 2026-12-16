@props(['name', 'description' => null, 'icon' => 'building', 'applications' => null])

<article {{ $attributes->class(['card', 'h-100']) }}>
    <div class="card-body d-flex gap-3">
        <span class="avatar bg-azure-lt">
            <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
        </span>
        <div>
            <h3 class="h4 mb-1">{{ $name }}</h3>
            @if ($description)
                <p class="text-secondary mb-2">{{ $description }}</p>
            @endif
            @if ($applications !== null)
                <x-ui.badge color="azure">{{ $applications }} aplikasi</x-ui.badge>
            @endif
            {{ $slot }}
        </div>
    </div>
</article>
