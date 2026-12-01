@extends('layouts.app')

@section('title', 'CyberZone - Редагувати мітку')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/filters.css') }}">
@endpush

@section('content')
<section class="site-page filters-page filters-form-page">
    <h1>Редагувати мітку</h1>

    <form method="POST" action="{{ route('filters.update', $filter) }}">
        @csrf
        @method('PUT')
        @include('filters._form')

        <div class="filters-actions">
            <button class="site-button" type="submit">Зберегти зміни</button>
            <a href="{{ route('filters.index') }}">До списку міток</a>
        </div>
    </form>
</section>
@endsection
