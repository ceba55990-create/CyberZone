<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? __('Welcome to CyberZone') }} — CyberZone</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="breeze-ui font-sans antialiased">
        <main class="min-h-screen flex flex-col justify-center items-center px-4 py-10 bg-cyber-bg" aria-labelledby="auth-heading">
            <div>
                <a href="{{ route('home') }}" aria-label="{{ __('Back to home') }}">
                    <x-application-logo />
                </a>
            </div>

            <div class="w-full max-w-md mt-6 p-6 sm:p-8 bg-cyber-card border border-cyber-border shadow-md rounded-xl">
                <h1 id="auth-heading" class="text-2xl font-semibold text-cyber-heading mb-6">{{ $title ?? __('Welcome to CyberZone') }}</h1>
                {{ $slot }}
            </div>
            <a class="mt-6 text-sm text-cyber-heading underline underline-offset-4 hover:text-white" href="{{ route('home') }}">{{ __('Back to home') }}</a>
        </main>
    </body>
</html>
