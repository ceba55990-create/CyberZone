<nav x-data="{ open: false }" @keydown.escape.stop="open = false" class="bg-cyber-nav border-b border-cyber-border">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 md:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('home') }}" aria-label="{{ __('Back to home') }}">
                        <x-application-logo />
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-6 md:-my-px md:ms-6 md:flex">
                    <x-nav-link :href="route('home')">
                        {{ __('Home') }}
                    </x-nav-link>
                    @hasanyrole('author|admin')
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard', 'cabinet')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    @endhasanyrole
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden md:flex md:items-center md:ms-6">
                <x-dropdown align="right" width="48" id="account-navigation">
                    <x-slot name="trigger">
                        <button type="button" x-ref="trigger" aria-label="{{ __('Account menu') }}" aria-controls="account-navigation" :aria-expanded="open.toString()" class="inline-flex max-w-40 items-center px-3 py-2 border border-cyber-border text-sm leading-4 font-medium rounded-md text-cyber-muted bg-cyber-card hover:text-cyber-text focus:outline-none transition ease-in-out duration-150">
                            <span class="truncate">{{ Auth::user()->name }}</span>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        @can('viewAny', \App\Models\Blog::class)
                        <x-dropdown-link :href="route('blog.admin')">{{ __('News administration') }}</x-dropdown-link>
                        @endcan
                        @role('admin')
                        <x-dropdown-link :href="route('filters.index')">{{ __('Tag management') }}</x-dropdown-link>
                        <x-dropdown-link :href="route('users.index')">{{ __('Users') }}</x-dropdown-link>
                        @endrole
                        @can('viewStats')
                        <x-dropdown-link :href="route('stats.pages')">{{ __('Statistics') }}</x-dropdown-link>
                        @endcan
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center md:hidden">
                <button type="button" @click="open = ! open" aria-label="{{ __('Toggle navigation') }}" aria-controls="mobile-navigation" :aria-expanded="open.toString()" class="inline-flex items-center justify-center p-2 rounded-md text-cyber-subtle hover:text-cyber-muted hover:bg-cyber-card focus:outline-none focus:bg-cyber-card focus:text-cyber-muted transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div id="mobile-navigation" :class="{'block': open, 'hidden': ! open}" class="hidden md:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('home')">
                {{ __('Home') }}
            </x-responsive-nav-link>
            @hasanyrole('author|admin')
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard', 'cabinet')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            @endhasanyrole
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-cyber-border">
            <div class="px-4">
                <div class="font-medium text-base text-cyber-heading">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-cyber-muted">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                @can('viewAny', \App\Models\Blog::class)
                <x-responsive-nav-link :href="route('blog.admin')">{{ __('News administration') }}</x-responsive-nav-link>
                @endcan
                @role('admin')
                <x-responsive-nav-link :href="route('filters.index')">{{ __('Tag management') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('users.index')">{{ __('Users') }}</x-responsive-nav-link>
                @endrole
                @can('viewStats')
                <x-responsive-nav-link :href="route('stats.pages')">{{ __('Statistics') }}</x-responsive-nav-link>
                @endcan
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
