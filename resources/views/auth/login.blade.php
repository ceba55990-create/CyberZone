<x-guest-layout>
    <x-slot name="title">{{ __('Log in') }}</x-slot>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="bg-cyber-nav rounded border-cyber-border text-cyber-accent shadow-sm focus:ring-violet-400" name="remember">
                <span class="ms-2 text-sm text-cyber-muted">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 mt-6">
            @if (Route::has('password.request'))
                <a class="underline text-sm text-cyber-muted hover:text-cyber-text rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-offset-cyber-card focus:ring-violet-400" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button>
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>

    <p class="mt-6 text-sm text-cyber-muted">
        {{ __("Don't have an account?") }}
        <a class="underline text-cyber-heading hover:text-white" href="{{ route('register') }}">{{ __('Register') }}</a>
    </p>
</x-guest-layout>
