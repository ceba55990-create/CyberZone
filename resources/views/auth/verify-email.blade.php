<x-guest-layout>
    <x-slot name="title">{{ __('Verify email') }}</x-slot>

    <div class="mb-4 text-sm text-cyber-muted">
        {{ __('Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.') }}
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 font-medium text-sm text-emerald-300">
            {{ __('A new verification link has been sent to the email address you provided during registration.') }}
        </div>
    @endif

    <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <div>
                <x-primary-button>
                    {{ __('Resend Verification Email') }}
                </x-primary-button>
            </div>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="underline text-sm text-cyber-muted hover:text-cyber-text rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-offset-cyber-card focus:ring-violet-400">
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
