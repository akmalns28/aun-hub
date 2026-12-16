@props(['name' => null, 'message' => null, 'errorBag' => 'default'])

@php($message ??= $name && isset($errors) ? $errors->getBag($errorBag)->first($name) : null)

@if ($message)
    <div {{ $attributes->class(['invalid-feedback', 'd-block' => $name !== null]) }}>{{ $message }}</div>
@endif
