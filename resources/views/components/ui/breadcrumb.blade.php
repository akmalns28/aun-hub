@props(['items' => []])

@if ($items)
    <nav {{ $attributes->merge(['aria-label' => 'Jejak navigasi']) }}>
        <ol class="breadcrumb mb-0">
            @foreach ($items as $item)
                @php($route = $item['route'] ?? null)
                <li @class(['breadcrumb-item', 'active' => $loop->last]) @if ($loop->last) aria-current="page" @endif>
                    @if (! $loop->last && $route && Route::has($route))
                        <a href="{{ route($route, $item['parameters'] ?? []) }}">{{ $item['label'] }}</a>
                    @else
                        {{ $item['label'] }}
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
