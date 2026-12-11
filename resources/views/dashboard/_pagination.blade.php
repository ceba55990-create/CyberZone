@if ($paginator->hasPages())
    <nav class="mt-6" aria-label="{{ __('Pagination Navigation') }}">
        <ul class="flex flex-wrap items-center gap-2 text-sm">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="block px-3 py-2 text-cyber-subtle" aria-disabled="true">{{ __('Previous') }}</span>
                @else
                    <a class="block px-3 py-2 rounded border border-cyber-border text-cyber-heading hover:border-violet-400" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('Previous') }}</a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="px-3 py-2 text-cyber-subtle" aria-disabled="true">{{ $element }}</span></li>
                @else
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span class="block px-3 py-2 rounded bg-cyber-accent text-white" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="block px-3 py-2 rounded border border-cyber-border text-cyber-heading hover:border-violet-400" href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a class="block px-3 py-2 rounded border border-cyber-border text-cyber-heading hover:border-violet-400" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('Next') }}</a>
                @else
                    <span class="block px-3 py-2 text-cyber-subtle" aria-disabled="true">{{ __('Next') }}</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
