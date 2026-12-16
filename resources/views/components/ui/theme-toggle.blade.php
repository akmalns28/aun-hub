@props(['label' => 'Tema'])

<label {{ $attributes->class(['d-inline-flex', 'align-items-center', 'gap-1', 'aun-theme-toggle']) }}>
    <span class="visually-hidden">{{ $label }}</span>
    <select class="form-select" data-theme-preference>
        <option value="system">Sistem</option>
        <option value="light">Terang</option>
        <option value="dark">Gelap</option>
    </select>
</label>
