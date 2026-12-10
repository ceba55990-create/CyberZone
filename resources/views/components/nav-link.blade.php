@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex items-center px-1 pt-1 border-b-2 border-cyber-accent text-sm font-medium leading-5 text-cyber-text focus:outline-none focus:border-violet-400 transition duration-150 ease-in-out'
            : 'inline-flex items-center px-1 pt-1 border-b-2 border-transparent text-sm font-medium leading-5 text-cyber-muted hover:text-cyber-text hover:border-cyber-border focus:outline-none focus:text-cyber-text focus:border-cyber-border transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
