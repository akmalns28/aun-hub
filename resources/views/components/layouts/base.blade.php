@props(['title' => null, 'lang' => 'id', 'csrf' => true, 'assets' => 'app'])

<!doctype html>
<html lang="{{ $lang }}" data-bs-theme="light">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($csrf)
        <meta name="csrf-token" content="{{ csrf_token() }}">
    @endif
    <title>{{ $title ? $title.' | AUN Hub' : 'AUN Hub' }}</title>
    @include('partials.theme')
    @if ($assets === 'app')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @elseif ($assets === 'optional-css')
        @php
            try {
                $stylesheet = \Illuminate\Support\Facades\Vite::asset('resources/css/app.css');
            } catch (\Illuminate\Foundation\ViteException) {
                $stylesheet = null;
            }
        @endphp
        @if ($stylesheet)
            <link rel="stylesheet" href="{{ $stylesheet }}">
        @endif
    @endif
    @stack('styles')
</head>

<body {{ $attributes }}>
    {{ $slot }}
    @stack('scripts')
</body>

</html>
