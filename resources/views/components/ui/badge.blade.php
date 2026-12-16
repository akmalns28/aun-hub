@props(['color' => 'primary'])

<span {{ $attributes->class(['badge', 'bg-'.$color.'-lt']) }}>{{ $slot }}</span>
