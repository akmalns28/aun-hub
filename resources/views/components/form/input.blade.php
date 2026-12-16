@props(['errorBag' => 'default'])

<x-form.control kind="input" :error-bag="$errorBag" :attributes="$attributes">
    @isset($hint)
        <x-slot:hint>{{ $hint }}</x-slot:hint>
    @endisset
    {{ $slot }}
</x-form.control>
