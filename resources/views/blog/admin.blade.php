@extends('layouts.app')

@section('title', 'CyberZone - Адміністрування новин')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/blog.css') }}">
@endpush

@section('content')
<section class="site-page blog-page">
    <h1>Адміністрування новин</h1>
    @include('blog._language')
    <p>
        @can('create', \App\Models\Blog::class)
        <a href="{{ route('blog.create') }}">Створити новину</a>
        @endcan
        <a href="{{ route('blog.index', $queryParams) }}">Публічний список</a>
    </p>

    @if (session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif

    @if ($errors->any())
        <ul class="blog-filter-error" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form class="blog-admin-filters" method="GET" action="{{ route('blog.admin') }}" aria-label="Пошук і фільтрація новин">
        @foreach ($languageParams as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <input type="hidden" name="sort" value="{{ $sort }}">
        <div>
            <label for="title">Назва новини</label>
            <input id="title" name="title" type="search" maxlength="200" value="{{ $input['title'] ?? '' }}">
        </div>
        <div>
            <label for="categoryName">Назва категорії</label>
            <input id="categoryName" name="categoryName" type="search" maxlength="100" value="{{ $input['categoryName'] ?? '' }}">
        </div>
        <div>
            <label for="category_id">Категорія</label>
            <select id="category_id" name="category_id">
                <option value="">Усі категорії</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->getKey() }}" @selected((string) ($input['category_id'] ?? '') === (string) $category->getKey())>{{ $category->category_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter_id">Тег</label>
            <select id="filter_id" name="filter_id">
                <option value="">Усі теги</option>
                @foreach ($filters as $tag)
                    <option value="{{ $tag->getKey() }}" @selected((string) ($input['filter_id'] ?? '') === (string) $tag->getKey())>{{ $tag->filter_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="blog-filter-actions">
            <button class="site-button" type="submit">Знайти</button>
            <a href="{{ route('blog.admin', $languageParams) }}">Скинути</a>
        </div>
    </form>

    <div class="blog-table-scroll">
        <table class="blog-table">
            <thead>
                <tr>
                    <th scope="col">№</th>
                    @foreach (['title' => 'Заголовок', 'categoryName' => 'Категорія', 'filtersCount' => 'Теги', 'created' => 'Дата'] as $field => $label)
                        @php($active = ltrim($sort, '-') === $field)
                        @php($descending = str_starts_with($sort, '-'))
                        <th scope="col" @if ($active) aria-sort="{{ $descending ? 'descending' : 'ascending' }}" @endif>
                            <a href="{{ route('blog.admin', array_replace(\Illuminate\Support\Arr::except($queryParams, ['page']), ['sort' => $sort === $field ? '-'.$field : $field])) }}"
                               @if ($field === 'filtersCount') title="Сортувати за кількістю тегів" aria-label="Теги: сортувати за кількістю" @endif>{{ $label }}@if ($active) <span aria-hidden="true">{{ $descending ? '↓' : '↑' }}</span>@endif</a>
                        </th>
                    @endforeach
                    <th scope="col">{{ __('Author', [], $lang) }}</th>
                    <th scope="col">Дії</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($blogs as $blog)
                    @php($content = $blog->localizedContent($lang))
                    <tr>
                        <td>{{ $blogs->firstItem() + $loop->index }}</td>
                        <td>{{ $content['title'] }}</td>
                        <td>{{ $blog->category?->category_name ?? 'Без категорії' }}</td>
                        <td>
                            <small>Кількість: {{ $blog->filters->count() }}</small><br>
                            @forelse ($blog->filters as $tag)
                                <span class="blog-admin-tag">{{ $tag->filter_name }}</span>
                            @empty
                                Без тегів
                            @endforelse
                        </td>
                        <td><time datetime="{{ $blog->dt_created->toIso8601String() }}">{{ $blog->dt_created->format('d.m.Y H:i') }}</time></td>
                        <td>{{ $blog->author?->name ?? __('Author not specified', [], $lang) }}</td>
                        <td>
                            <div class="blog-actions">
                                <a href="{{ route('blog.show', ['blog' => $blog] + $queryParams) }}">Переглянути</a>
                                @can('update', $blog)
                                <a href="{{ route('blog.edit', $blog) }}">Редагувати</a>
                                <a href="{{ route('blog.tags', ['blog' => $blog] + $queryParams) }}">Керувати мітками</a>
                                @endcan
                                @can('delete', $blog)
                                <form method="POST" action="{{ route('blog.destroy', $blog) }}"
                                      onsubmit="return confirm('Видалити цю новину?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">Видалити</button>
                                </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" role="status">
                            @if ($blogs->total() > 0)
                                На цій сторінці новин немає.
                                <a href="{{ route('blog.admin', \Illuminate\Support\Arr::except($queryParams, ['page'])) }}">До першої сторінки результатів</a>
                            @elseif (collect($input)->contains(fn ($value) => $value !== null && $value !== ''))
                                За заданими умовами новин не знайдено. Змініть умови пошуку або скиньте фільтри.
                            @else
                                Новин поки немає.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $blogs->links('blog._pagination') }}
</section>
@endsection
