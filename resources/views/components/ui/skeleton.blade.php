@props(['label' => 'Memuat konten', 'lines' => 3])

<div {{ $attributes->class(['placeholder-glow'])->merge(['role' => 'status']) }}>
    <span class="visually-hidden">{{ $label }}</span>
    <div aria-hidden="true">
        @if ($slot->isNotEmpty())
            {{ $slot }}
        @else
            @for ($line = 0; $line < $lines; $line++)
                <span @class(['placeholder', 'd-block', 'mb-2', $line === 0 ? 'col-8' : 'col-12'])></span>
            @endfor
        @endif
    </div>
</div>
