@props(['label' => 'Memuat data', 'small' => false])

<div {{ $attributes->class(['d-inline-flex', 'align-items-center', 'gap-2'])->merge(['role' => 'status']) }}>
    <span @class(['spinner-border', 'spinner-border-sm' => $small]) aria-hidden="true"></span>
    <span>{{ $slot->isEmpty() ? $label : $slot }}</span>
</div>
