@props(['title' => null])

<div {{ $attributes->class(['card']) }}>
    @isset($header)
        <div class="card-header">{{ $header }}</div>
    @elseif ($title)
        <div class="card-header"><h2 class="card-title">{{ $title }}</h2></div>
    @endisset
    <div class="card-body">{{ $slot }}</div>
    @isset($footer)
        <div class="card-footer">{{ $footer }}</div>
    @endisset
</div>
