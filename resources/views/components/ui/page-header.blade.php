@props(['title', 'description' => null, 'pretitle' => null])

<div {{ $attributes->class(['page-header']) }}>
    <div class="container-xl">
        <div class="row align-items-center g-2">
            <div class="col">
                @if ($pretitle)
                    <div class="page-pretitle">{{ $pretitle }}</div>
                @endif
                <h1 class="page-title">{{ $title }}</h1>
                @if ($description)
                    <p class="text-secondary mt-1 mb-0">{{ $description }}</p>
                @endif
                {{ $slot }}
            </div>
            @isset($actions)
                <div class="col-12 col-md-auto ms-auto d-flex flex-wrap gap-2">{{ $actions }}</div>
            @endisset
        </div>
    </div>
</div>
