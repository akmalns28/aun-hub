@props(['title' => null, 'homeRoute' => 'home', 'identity' => null, 'navigation' => null])

<x-layouts.public :title="$title" :home-route="$homeRoute" :identity="$identity"
    :navigation="$navigation ?? [...config('navigation.public'), ...config('navigation.employee')]" :attributes="$attributes">
    {{ $slot }}
</x-layouts.public>
