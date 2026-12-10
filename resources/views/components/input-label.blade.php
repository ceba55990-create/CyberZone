@props(['value'])

<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-cyber-text']) }}>
    {{ $value ?? $slot }}
</label>
