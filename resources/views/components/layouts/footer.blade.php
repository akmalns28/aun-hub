@php($supportEmail = filter_var(config('app.support_email'), FILTER_VALIDATE_EMAIL))

<footer {{ $attributes->class(['footer', 'footer-transparent']) }}>
    <div class="container-xl d-flex flex-column flex-sm-row flex-wrap justify-content-between gap-2 text-secondary">
        <span>© {{ now()->year }} PT Ari Utsaha Nusantara. All rights reserved.</span>
        <div class="d-flex flex-wrap gap-3">
            @if ($supportEmail)
                <a class="link-secondary" href="mailto:{{ str_replace('%40', '@', rawurlencode($supportEmail)) }}">Contact Us</a>
            @else
                <span>Contact Us</span>
            @endif
            <span>v{{ config('app.version') }}</span>
        </div>
    </div>
</footer>
