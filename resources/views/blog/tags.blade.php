@extends('layouts.app')

@section('title', 'CyberZone - Керувати мітками')

@section('content')
<section class="site-page blog-tags-page">
    <h1>Керувати мітками</h1>
    <p>{{ $content['title'] }}</p>
    @include('blog._language')
    <p id="tags-help">Знайдіть мітки в одному зі списків, виділіть потрібні та перенесіть їх кнопками. Щоб очистити всі мітки новини, приберіть їх зі списку вибраних і збережіть зміни.</p>

    @php($selectedValues = old('filters', $errors->any() ? [] : $selectedFilters))
    @php($selectedValues = is_array($selectedValues) ? array_map('strval', array_filter($selectedValues, 'is_scalar')) : [])
    @php($filterErrors = array_merge($errors->get('filters'), ...array_values($errors->get('filters.*'))))

    <form method="POST" action="{{ route('blog.tags.store', ['blog' => $blog] + $queryParams) }}">
        @csrf
        <div class="blog-duallist-field">
            <label for="tags">Мітки новини</label>
            <select id="tags" name="filters[]" multiple size="10" data-blog-duallist
                    aria-describedby="tags-help{{ $filterErrors ? ' filters-error' : '' }}"
                    aria-invalid="{{ $filterErrors ? 'true' : 'false' }}">
                @foreach ($filters as $filter)
                    <option value="{{ $filter->getKey() }}" @selected(in_array((string) $filter->getKey(), $selectedValues, true))>{{ $filter->filter_name }}</option>
                @endforeach
            </select>
            @if ($filterErrors)
                <div id="filters-error" role="alert">
                    @foreach (array_unique($filterErrors) as $message)
                        <p>{{ $message }}</p>
                    @endforeach
                </div>
            @endif
        </div>
        @if ($filters->isEmpty())
            <p>Міток поки немає. <a href="{{ route('filters.create') }}">Створити мітку</a></p>
        @endif
        <div class="blog-tags-actions">
            <button class="site-button" type="submit">Зберегти мітки</button>
            <a href="{{ route('blog.show', ['blog' => $blog] + $queryParams) }}">До новини</a>
        </div>
    </form>
</section>
@endsection
