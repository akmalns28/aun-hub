@props([
    'name',
    'label',
    'kind' => 'input',
    'id' => null,
    'type' => 'text',
    'value' => null,
    'checked' => false,
    'options' => [],
    'placeholder' => 'Pilih opsi',
    'feedback' => 'Periksa kembali nilai kolom ini.',
    'errorBag' => 'default',
])

@php
    $multiple = $kind === 'multiple';
    $select = in_array($kind, ['select', 'searchable', 'multiple'], true);
    $check = in_array($kind, ['checkbox', 'switch'], true);
    $key = rtrim(preg_replace('/\[([^\]]*)\]/', '.$1', $name), '.');
    $id ??= 'field-'.\Illuminate\Support\Str::uuid();
    $name = $multiple && ! str_ends_with($name, '[]') ? $name.'[]' : $name;
    $errorsForForm = isset($errors) ? $errors->getBag($errorBag) : null;
    $error = $errorsForForm?->first($key) ?: ($multiple ? $errorsForForm?->first($key.'.*') : null);
    $descriptionIds = array_filter([$attributes->get('aria-describedby'), $id.'-feedback', isset($hint) ? $id.'-hint' : null]);
    $required = $attributes->has('required') && $attributes->get('required') !== false;
    $attributes = $attributes->except('aria-describedby')->merge(['id' => $id, 'name' => $name, 'aria-invalid' => $error ? 'true' : null])
        ->merge(['aria-describedby' => implode(' ', $descriptionIds)]);
    $current = old($key, $check ? ($checked ? ($value ?? '1') : null) : $value);
    $selected = array_map('strval', array_filter((array) $current, 'is_scalar'));
    $text = is_scalar($current) ? (string) $current : '';
@endphp

<div @class(['aun-form-field' => ! $check, 'form-check' => $check, 'form-switch' => $kind === 'switch'])>
    @unless ($check)
        <label @class(['form-label', 'required' => $required]) for="{{ $id }}">{{ $label }}</label>
    @endunless

    @if ($select)
        <select {{ $attributes->class(['form-select', 'is-invalid' => $error]) }}
            @if ($multiple) multiple @endif
            @if ($kind !== 'select') data-tom-select data-placeholder="{{ $placeholder }}" @endif>
            @if (! $multiple && $placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $option => $optionLabel)
                <option value="{{ $option }}" @selected(in_array((string) $option, $selected, true))>{{ $optionLabel }}</option>
            @endforeach
            {{ $slot }}
        </select>
    @elseif ($kind === 'textarea')
        <textarea {{ $attributes->class(['form-control', 'is-invalid' => $error]) }}>{{ $text }}</textarea>
    @elseif ($check)
        <input type="hidden" name="{{ $name }}" value="0"
            @disabled($attributes->has('disabled') && $attributes->get('disabled') !== false)
            @if ($attributes->has('form')) form="{{ $attributes->get('form') }}" @endif>
        <input type="checkbox" value="{{ $value ?? '1' }}" @checked($text === (string) ($value ?? '1'))
            @if ($kind === 'switch') role="switch" @endif
            {{ $attributes->class(['form-check-input', 'is-invalid' => $error]) }}>
        <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
    @else
        <input type="{{ $type }}" @if (! in_array($type, ['password', 'file'], true)) value="{{ $text }}" @endif
            {{ $attributes->class(['form-control', 'is-invalid' => $error]) }}>
    @endif

    @isset($hint)
        <div class="form-hint" id="{{ $id }}-hint">{{ $hint }}</div>
    @endisset
    <x-form.validation-error :id="$id.'-feedback'" :message="$error ?: $feedback" />
</div>
