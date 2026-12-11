<x-app-layout>
    <x-slot name="title">{{ __('Profile') }}</x-slot>

    <x-slot name="header">
        <h1 class="font-semibold text-xl text-cyber-heading leading-tight">
            {{ __('Profile') }}
        </h1>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-cyber-card border border-cyber-border shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-cyber-card border border-cyber-border shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            @unless ($user->hasRole('admin'))
                <div class="p-4 sm:p-8 bg-cyber-card border border-cyber-border shadow sm:rounded-lg">
                    <div class="max-w-xl">
                        @include('profile.partials.delete-user-form')
                    </div>
                </div>
            @endunless
        </div>
    </div>
</x-app-layout>
