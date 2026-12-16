@props([
    'title' => null,
    'homeRoute' => null,
    'navigation' => config('navigation.public'),
    'identity' => null,
    'loginUrl' => null,
    'loginLabel' => 'Masuk dengan SSO',
])

@php
    $homeRoute ??= auth('web')->check() ? 'portal' : 'home';
    $homeUrl = route($homeRoute);
    $onHome = request()->routeIs($homeRoute);
@endphp

<x-layouts.base :title="$title" :attributes="$attributes">
    <div class="page">
        <header class="navbar navbar-expand-lg" aria-label="Navigasi utama">
            <div class="container-xl aun-portal-navbar">
                <a class="navbar-brand gap-2" href="{{ $homeUrl }}">
                    <i class="ti ti-apps" aria-hidden="true"></i> AUN Hub
                </a>
                @if ($navigation !== [])
                    <button class="navbar-toggler order-lg-3" type="button" data-bs-toggle="collapse"
                        data-bs-target="#portal-nav" aria-controls="portal-nav" aria-expanded="false"
                        aria-label="Buka navigasi">
                        <span class="navbar-toggler-icon"></span>
                    </button>
                    <nav id="portal-nav" class="navbar-collapse collapse order-last order-lg-0" aria-label="Portal">
                        <ul class="navbar-nav gap-lg-1">
                            @foreach ($navigation as $item)
                                @php
                                    $fragment = $item['fragment'] ?? null;
                                    $active = $onHome && $fragment === null;
                                    $href = $fragment === null ? $homeUrl : ($onHome ? '' : $homeUrl).'#'.$fragment;
                                @endphp
                                <li @class(['nav-item', 'active' => $active])>
                                    <a class="nav-link" href="{{ $href }}"
                                        @if ($active) aria-current="page" @endif>{{ $item['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
                <div class="d-flex align-items-center gap-2 ms-lg-auto">
                    @if ($identity)
                        <x-layouts.profile-menu :identity="$identity" />
                    @elseif ($loginUrl)
                        <a class="btn btn-outline-primary" href="{{ $loginUrl }}">{{ $loginLabel }}</a>
                    @else
                        <x-ui.button variant="outline-primary" disabled>Login</x-ui.button>
                    @endif
                </div>
            </div>
        </header>

        <main id="main-content" class="page-wrapper">
            {{ $slot }}
        </main>

        <x-layouts.footer />
    </div>
</x-layouts.base>
