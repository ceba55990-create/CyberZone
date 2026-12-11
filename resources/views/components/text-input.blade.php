@props(['disabled' => false, 'errorBag' => 'default'])

@php
    $field = $attributes->get('name');
    $hasError = $field && $errors->getBag($errorBag)->has($field);
    $errorId = $attributes->get('id', $field).'-error';
@endphp

<input @disabled($disabled) {{ $attributes->merge([
    'class' => 'bg-cyber-nav text-cyber-text border-cyber-border placeholder:text-cyber-subtle focus:border-violet-400 focus:ring-violet-400 rounded-md shadow-sm disabled:opacity-50',
    'aria-invalid' => $hasError ? 'true' : null,
    'aria-describedby' => $hasError ? $errorId : null,
]) }}>
