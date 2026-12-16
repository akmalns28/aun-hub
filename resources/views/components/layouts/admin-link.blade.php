@props(['item', 'icon' => null])

@if ($item['enabled'])
    <a @class(['nav-link', 'active' => $item['active']]) href="{{ route($item['route']) }}"
        @if ($item['active']) aria-current="page" @endif>
        @if ($icon)
            <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
        @endif
        <span>{{ $item['label'] }}</span>
    </a>
@else
    <span class="nav-link disabled" aria-disabled="true">
        @if ($icon)
            <i class="ti ti-{{ $icon }}" aria-hidden="true"></i>
        @endif
        <span>{{ $item['label'] }}</span>
        <span class="small text-secondary ms-auto">Segera</span>
    </span>
@endif
