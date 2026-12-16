@props(['navigation', 'canView' => null, 'routeOverrides' => [], 'showUnavailable' => false])

@php
    $canView ??= fn (array $item): bool => Gate::allows($item['permission']);
@endphp

<ul class="navbar-nav aun-admin-nav">
    @foreach ($navigation as $section)
        @php
            $items = array_map(function ($item) use ($routeOverrides) {
                $route = $item['route'] ?? null;
                $route = $routeOverrides[$route] ?? $route;
                $item['route'] = $route;
                $item['enabled'] = $route && Route::has($route);
                $item['active'] = $item['enabled'] && request()->routeIs($route);

                return $item;
            }, $section['items']);
            $items = array_filter($items, fn (array $item): bool => ($showUnavailable || $item['enabled']) && $canView($item));
            $active = in_array(true, array_column($items, 'active'), true);
        @endphp

        @continue($items === [])

        @isset($section['label'])
            <li @class(['nav-item', 'active' => $active])>
                <details @if ($active) open @endif>
                    <summary class="nav-link aun-nav-summary">
                        <i class="ti ti-{{ $section['icon'] }}" aria-hidden="true"></i>
                        <span>{{ $section['label'] }}</span>
                        <i class="ti ti-chevron-down ms-auto" aria-hidden="true"></i>
                    </summary>
                    <ul class="list-unstyled mb-1 ps-3">
                        @foreach ($items as $item)
                            <li><x-layouts.admin-link :item="$item" /></li>
                        @endforeach
                    </ul>
                </details>
            </li>
        @else
            @foreach ($items as $item)
                <li @class(['nav-item', 'active' => $item['active']])>
                    <x-layouts.admin-link :item="$item" :icon="$section['icon']" />
                </li>
            @endforeach
        @endisset
    @endforeach
</ul>
