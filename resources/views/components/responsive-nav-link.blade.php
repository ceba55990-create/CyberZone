@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full ps-3 pe-4 py-2 border-l-4 border-cyber-accent text-start text-base font-medium text-cyber-heading bg-cyber-nav focus:outline-none focus:text-cyber-heading focus:bg-cyber-card focus:border-violet-400 transition duration-150 ease-in-out'
            : 'block w-full ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-cyber-muted hover:text-cyber-heading hover:bg-cyber-nav hover:border-cyber-border focus:outline-none focus:text-cyber-heading focus:bg-cyber-nav focus:border-cyber-border transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
