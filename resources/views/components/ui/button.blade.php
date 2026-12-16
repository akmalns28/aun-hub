@props(['variant' => 'primary', 'icon' => null, 'type' => 'button'])

<button {{ $attributes->class(['btn', 'btn-'.$variant])->merge(['type' => $type]) }}>
    @if ($icon)
        <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
    @endif
    {{ $slot }}
</button>
