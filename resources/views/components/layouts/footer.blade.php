@props(['homeUrl'])

<footer {{ $attributes->class(['footer', 'footer-transparent']) }}>
    <div class="container-xl d-flex flex-wrap gap-2 justify-content-between">
        <a class="link-secondary" href="{{ $homeUrl }}">AUN Hub</a>
        <a class="link-secondary" href="#main-content">Kembali ke konten</a>
    </div>
</footer>
