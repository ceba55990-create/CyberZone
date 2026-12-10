@extends('layouts.app')

@section('title', 'Користувачі — CyberZone')

@push('styles')
<style>
    .users-page { max-width: 950px; }
    .users-table-scroll { overflow-x: auto; }
    .users-table { width: 100%; border-collapse: collapse; color: #cbd5e1; }
    .users-table th, .users-table td { padding: 14px; text-align: left; border-bottom: 1px solid #30334f; }
    .users-table th { color: #c4b5fd; }
    .users-table time { white-space: nowrap; }
    .users-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
    .users-actions button { padding: 6px 10px; border: 1px solid #7f1d1d; border-radius: 6px; background: transparent; color: #fca5a5; cursor: pointer; }
    .users-pagination { padding: 20px 0 0; background: transparent; border: 0; }
    .users-pagination ul { display: flex; flex-wrap: wrap; gap: 8px; padding: 0; margin: 0; list-style: none; }
    .users-pagination a, .users-pagination span { display: block; padding: 8px 12px; border: 1px solid #30334f; border-radius: 6px; color: #cbd5e1; text-decoration: none; }
    .users-pagination [aria-current="page"] { background: #7c3aed; color: white; }
    .users-pagination a:hover { border-color: #a78bfa; }
    .users-pagination a:focus-visible { outline: 2px solid #c4b5fd; outline-offset: 3px; }
</style>
@endpush

@section('content')
<section class="site-page users-page">
    <h1>Користувачі CyberZone</h1>
    @if (session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif
    <div class="users-table-scroll">
        <table class="users-table">
            <caption class="users-caption">Перелік користувачів за іменем</caption>
            <thead>
                <tr>
                    <th scope="col">№</th>
                    <th scope="col">Ім’я користувача</th>
                    <th scope="col">Ролі</th>
                    <th scope="col">Дата реєстрації</th>
                    <th scope="col">Дії</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>{{ $users->firstItem() + $loop->index }}</td>
                        <td>{{ $user->name }}</td>
                        <td>{{ $user->roles->pluck('name')->join(', ') ?: '—' }}</td>
                        <td>
                            @if ($user->created_at)
                                <time datetime="{{ $user->created_at->toDateString() }}">{{ $user->created_at->format('d.m.Y') }}</time>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <div class="users-actions">
                                @can('update', $user)
                                    <a href="{{ route('users.edit', $user) }}">Редагувати</a>
                                @endcan
                                @can('delete', $user)
                                    <form method="POST" action="{{ route('users.destroy', $user) }}" onsubmit="return confirm('Видалити цього користувача?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit">Видалити</button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Користувачів поки немає.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $users->links('users._pagination') }}
</section>
@endsection
