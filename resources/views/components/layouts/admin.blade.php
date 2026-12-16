@props([
    'title',
    'description' => null,
    'breadcrumbs' => [],
    'identity' => null,
    'navigation' => config('navigation.admin'),
    'routeOverrides' => [],
    'canView' => null,
    'homeRoute' => 'home',
])

<x-layouts.base :title="$title" :attributes="$attributes">
    <div class="page">
        <aside class="navbar navbar-vertical navbar-expand-lg" aria-label="Administrasi">
            <div class="container-fluid">
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#admin-nav"
                    aria-controls="admin-nav" aria-expanded="false" aria-label="Buka navigasi administrasi">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <a class="navbar-brand gap-2" href="{{ route($homeRoute) }}">
                    <i class="ti ti-apps" aria-hidden="true"></i> AUN Hub
                </a>
                <nav id="admin-nav" class="collapse navbar-collapse" aria-label="Menu administrasi">
                    <x-layouts.admin-nav :navigation="$navigation" :can-view="$canView" :route-overrides="$routeOverrides" />
                </nav>
            </div>
        </aside>

        <div class="page-wrapper aun-admin-content">
            <header class="navbar">
                <div class="container-xl d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <x-ui.breadcrumb :items="$breadcrumbs" />
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <x-ui.theme-toggle />
                        @if ($identity)
                            <x-layouts.profile-menu :identity="$identity" />
                        @endif
                    </div>
                </div>
            </header>
            <main id="main-content">
                <x-ui.page-header :title="$title" :description="$description">
                    @isset($actions)
                        <x-slot:actions>{{ $actions }}</x-slot:actions>
                    @endisset
                </x-ui.page-header>

                <div class="page-body">
                    <div class="container-xl">{{ $slot }}</div>
                </div>
            </main>
        </div>
    </div>
</x-layouts.base>
