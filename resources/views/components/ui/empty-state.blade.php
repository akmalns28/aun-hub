@props(['title', 'description' => null, 'icon' => 'inbox'])

<div {{ $attributes->class(['empty']) }}>
    <div class="empty-img text-secondary">
        <i class="ti ti-{{ $icon }} fs-1" aria-hidden="true"></i>
    </div>
    <h3 class="empty-title">{{ $title }}</h3>
    @if ($description)
        <p class="empty-subtitle text-secondary">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="empty-action">{{ $slot }}</div>
    @endif
</div>
