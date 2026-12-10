@extends('layouts.app')

@section('title')CyberZone - {{ $content['title'] }}@endsection

@section('content')
<section class="site-page">
    <h1>{{ $content['title'] }}</h1>
    @include('blog._language')

    @if (session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif

    <p>Категорія: {{ $blog->category?->category_name ?? 'Без категорії' }}</p>
    <p>{{ $blog->author ? __('Author', [], $lang).': '.$blog->author->name : __('Author not specified', [], $lang) }}</p>
    <p>Дата публікації: <time datetime="{{ $blog->dt_created->toIso8601String() }}">{{ $blog->dt_created->format('d.m.Y H:i') }}</time></p>

    @if ($blog->filters->isNotEmpty())
        <div class="blog-filter-tags" aria-label="Мітки новини">
            @foreach ($blog->filters as $filter)
                <span class="blog-filter-tag">{{ $filter->filter_name }}</span>
            @endforeach
        </div>
    @endif

    @if ($content['description'] !== null && $content['description'] !== '')
        <p>{{ $content['description'] }}</p>
    @endif

    <div>{!! nl2br(e($content['text'] ?? '')) !!}</div>

    <p>
        @auth
        <a href="{{ route('blog.edit', $blog) }}">Редагувати</a>
        @endauth
        @auth
        <a href="{{ route('blog.tags', ['blog' => $blog] + $queryParams) }}">Керувати мітками</a>
        @endauth
        <a href="{{ route('blog.index', $queryParams) }}">До списку новин</a>
    </p>
    @auth
    <form method="POST" action="{{ route('blog.destroy', $blog) }}"
          onsubmit="return confirm('Видалити цю новину?')">
        @csrf
        @method('DELETE')
        <button type="submit">Видалити</button>
    </form>
    @endauth
</section>
@endsection
