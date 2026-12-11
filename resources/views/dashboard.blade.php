<x-app-layout>
    <x-slot name="title">{{ __('Dashboard') }}</x-slot>

    <x-slot name="header">
        <h1 class="font-semibold text-xl text-cyber-heading leading-tight">
            {{ __('Dashboard') }}
        </h1>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <section class="bg-cyber-card border border-cyber-border rounded-xl p-6 text-cyber-text">
                <h2 class="text-xl font-semibold text-cyber-heading">{{ __('Welcome, :name!', ['name' => auth()->user()->name]) }}</h2>
                <p class="mt-2 text-cyber-muted">{{ __("You're logged in!") }}</p>
                <p class="mt-2">{{ __('Role') }}: {{ $isAdmin ? __('Administrator') : __('Author') }}</p>
                @if ($isAdmin)
                <p class="mt-4">{{ __('News total: :count', ['count' => $newsCount]) }}</p>
                <p class="mt-2">{{ __('Authors total: :count', ['count' => $authorCount]) }}</p>
                <div class="mt-4 flex flex-wrap gap-4">
                    <a class="text-cyber-heading underline" href="{{ route('blog.admin') }}">{{ __('News administration') }}</a>
                    <a class="text-cyber-heading underline" href="{{ route('users.index') }}">{{ __('Users') }}</a>
                    @can('viewStats')
                    <a class="text-cyber-heading underline" href="{{ route('stats.pages') }}">{{ __('Statistics') }}</a>
                    @endcan
                </div>
                @else
                <p class="mt-4">{{ __('Your news total: :count', ['count' => $newsCount]) }}</p>
                @endif
                @can('create', \App\Models\Blog::class)
                <a href="{{ route('blog.create') }}" class="inline-flex mt-4 px-4 py-2 rounded-md bg-cyber-accent text-white hover:bg-cyber-accent-hover">{{ __('Create news') }}</a>
                @endcan
            </section>

            @if (! $isAdmin)
            <section class="bg-cyber-card border border-cyber-border rounded-xl p-6" aria-labelledby="my-news-heading">
                <h2 id="my-news-heading" class="text-xl font-semibold text-cyber-heading">{{ __('My news') }}</h2>
                <div class="mt-6 space-y-4">
                    @forelse ($blogs as $blog)
                        @php($content = $blog->localizedContent($lang))
                        <article class="rounded-lg border border-cyber-border p-4">
                            <h3 class="text-lg font-medium text-cyber-heading break-words">{{ $content['title'] }}</h3>
                            <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm text-cyber-muted">
                                <div><dt class="inline">{{ __('Category') }}:</dt> <dd class="inline">{{ $blog->category?->category_name ?? __('Uncategorized') }}</dd></div>
                                <div><dt class="inline">{{ __('Created') }}:</dt> <dd class="inline"><time datetime="{{ $blog->dt_created->toIso8601String() }}">{{ $blog->dt_created->format('d.m.Y H:i') }}</time></dd></div>
                            </dl>
                            <div class="mt-4 flex flex-wrap gap-4">
                                <a class="text-cyber-heading underline underline-offset-4 hover:text-white" href="{{ route('blog.show', ['blog' => $blog, 'lang' => $lang]) }}">{{ __('View') }}</a>
                                @can('update', $blog)
                                <a class="text-cyber-heading underline underline-offset-4 hover:text-white" href="{{ route('blog.edit', ['blog' => $blog, 'lang' => $lang]) }}">{{ __('Edit') }}</a>
                                @endcan
                            </div>
                        </article>
                    @empty
                        <p class="text-cyber-muted" role="status">{{ $newsCount > 0 ? __('No news on this page.') : __("You haven't created any news yet.") }}</p>
                        @if ($newsCount > 0)
                            <a class="text-cyber-heading underline" href="{{ route(request()->route()->getName(), request()->except('page')) }}">{{ __('Back to the first page') }}</a>
                        @endif
                    @endforelse
                </div>

                {{ $blogs->links('dashboard._pagination') }}
            </section>
            @endif
        </div>
    </div>
</x-app-layout>
