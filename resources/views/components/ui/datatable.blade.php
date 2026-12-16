@props(['label', 'enhance' => true, 'exports' => true])

<div class="aun-table-panel">
    <table {{ $attributes->class(['table', 'table-vcenter', 'table-striped', 'w-100'])->merge(['aria-label' => $label]) }}
        @if ($enhance) data-ui-table data-exports="{{ $exports ? 'true' : 'false' }}" @endif>
        <thead>{{ $head }}</thead>
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
