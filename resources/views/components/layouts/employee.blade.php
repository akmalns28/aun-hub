@props(['title' => null, 'homeRoute' => null, 'identity' => null, 'navigation' => null])

@php
    $user = auth('web')->user();
    $homeRoute ??= $user?->cannot('portal.access') ? 'settings' : 'portal';
    if ($identity === null && $user !== null) {
        $identity = ['name' => $user->name, 'email' => $user->email, 'can_logout' => true];
    }
@endphp

<x-layouts.public :title="$title" :home-route="$homeRoute" :identity="$identity"
    :navigation="$navigation ?? [...config('navigation.public'), ...config('navigation.employee')]" :attributes="$attributes">
    {{ $slot }}
</x-layouts.public>
