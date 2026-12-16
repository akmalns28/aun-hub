@push('styles')
    <style>
        [data-bs-theme="light"] { color-scheme: light; }
        [data-bs-theme="dark"] { color-scheme: dark; }

        .aun-error-page {
            background: var(--tblr-body-bg, Canvas);
            color: var(--tblr-body-color, CanvasText);
            display: grid;
            min-height: 100vh;
            place-items: center;
            margin: 0;
            padding: 1.5rem;
            box-sizing: border-box;
            font-family: var(--tblr-font-sans-serif, system-ui, sans-serif);
        }

        .aun-error-page main { text-align: center; max-width: 32rem; }
        .aun-error-page h1 { margin: 0.5rem 0; }
        .aun-error-page p { margin: 0 0 1.5rem; }
        .aun-error-code { color: var(--tblr-primary-text, LinkText); font-size: 3rem; font-weight: 600; }
    </style>
@endpush

<x-layouts.base :title="$title" :csrf="false" assets="optional-css" class="aun-error-page">
    <main>
        <div class="aun-error-code">{{ $status }}</div>
        <h1>{{ $title }}</h1>
        <p class="text-secondary">{{ $message }}</p>
        @hasSection('error-actions')
            @yield('error-actions')
        @else
            <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
        @endif
    </main>
</x-layouts.base>
