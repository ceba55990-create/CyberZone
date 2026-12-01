@extends('layouts.app')

@section('title', 'CyberZone - Мітки')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/filters.css') }}">
@endpush

@section('content')
<section class="site-page filters-page">
    <div class="filters-header">
        <h1>Мітки</h1>
        <a class="site-button" href="{{ route('filters.create') }}">Створити мітку</a>
    </div>

    @if (session('success'))
        <p class="filters-success" role="status">{{ session('success') }}</p>
    @endif

    <p>Усього міток: {{ $filters->total() }}</p>

    <div class="filters-table-scroll">
        <table class="filters-table">
            <thead>
                <tr>
                    <th scope="col">№</th>
                    <th scope="col">Назва</th>
                    <th scope="col">Опис</th>
                    <th scope="col">Кількість новин</th>
                    <th scope="col">Дії</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($filters as $filter)
                    <tr>
                        <td>{{ $filters->firstItem() + $loop->index }}</td>
                        <td>{{ $filter->filter_name }}</td>
                        <td>{{ $filter->filter_description ?? 'Без опису' }}</td>
                        <td>{{ $filter->blogs_count }}</td>
                        <td>
                            <div class="filters-actions">
                                <a href="{{ route('filters.edit', $filter) }}">Редагувати</a>
                                <form method="POST" action="{{ route('filters.destroy', $filter) }}"
                                      onsubmit="return confirm('Видалити цю мітку? Новини залишаться.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="site-button filters-button-danger" type="submit">Видалити</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Міток поки немає.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $filters->links('filters._pagination') }}
</section>
@endsection
