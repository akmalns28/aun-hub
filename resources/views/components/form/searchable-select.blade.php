@props(['errorBag' => 'default'])

<x-form.control kind="searchable" :error-bag="$errorBag" :attributes="$attributes">
    @isset($hint)
        <x-slot:hint>{{ $hint }}</x-slot:hint>
    @endisset
    {{ $slot }}
</x-form.control>
