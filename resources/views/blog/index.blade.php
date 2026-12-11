@extends('layouts.app')

@section('title', 'CyberZone - Новини')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/blog.css') }}">
@endpush

@section('content')
<section class="site-page blog-page">
    <h1>Новини CyberZone</h1>
    @include('blog._language')
    @can('create', \App\Models\Blog::class)
    <p><a href="{{ route('blog.create') }}">Створити новину</a></p>
    @endcan
    @can('viewAny', \App\Models\Blog::class)
    <p><a href="{{ route('blog.admin', $queryParams) }}">Адміністрування новин</a></p>
    @endcan

    @php($filterQuery = \Illuminate\Support\Arr::except($queryParams, ['filter', 'page']))
    <nav class="blog-filter-panel" aria-label="Фільтр новин за мітками">
        <h2>Мітки новин</h2>
        <ul>
            <li>
                <a href="{{ route('blog.index', $filterQuery) }}" @if ($filterId === null) aria-current="true" @endif>Усі новини</a>
            </li>
            @foreach ($filters as $filter)
                <li>
                    <a href="{{ route('blog.index', ['filter' => $filter->getKey()] + $filterQuery) }}"
                       @if ($filterId === $filter->getKey()) aria-current="true" @endif>{{ $filter->filter_name }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    @error('filter')
        <p class="blog-filter-error" role="alert">{{ $message }}</p>
    @enderror

    @if (session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif

    <div class="blog-cards">
        @forelse ($blogs as $blog)
            @include('blog._item', ['blog' => $blog])
        @empty
            @if ($activeFilter)
                <div class="blog-empty-state" role="status">
                    @if ($blogs->total() === 0)
                        <h2>За міткою «{{ $activeFilter->filter_name }}» новин поки немає.</h2>
                        <p>Оберіть іншу мітку або перегляньте всі новини.</p>
                    @else
                        <h2>На цій сторінці новин немає.</h2>
                        <p><a href="{{ route('blog.index', ['filter' => $filterId] + $filterQuery) }}">До першої сторінки результатів</a></p>
                    @endif
                    <a href="{{ route('blog.index', $filterQuery) }}">Усі новини</a>
                </div>
            @else
                <p>Новин поки немає.</p>
            @endif
        @endforelse
    </div>

    {{ $blogs->links('blog._pagination') }}
</section>
@endsection
