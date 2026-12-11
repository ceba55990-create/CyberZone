@extends('layouts.app')

@section('title', 'Редагування користувача — CyberZone')

@push('styles')
<style>
    .user-edit-form { display: grid; gap: 18px; max-width: 600px; }
    .user-edit-form label { display: block; margin-bottom: 6px; }
    .user-edit-form input[type="text"], .user-edit-form input[type="email"] { box-sizing: border-box; width: 100%; padding: 10px 12px; border: 1px solid #30334f; border-radius: 6px; background: #0f1020; color: #cbd5e1; }
    .user-edit-form fieldset { padding: 16px; border: 1px solid #30334f; border-radius: 6px; }
    .user-edit-form .user-role-option { display: flex; align-items: center; gap: 10px; }
    .user-edit-form input[type="checkbox"] { accent-color: #7c3aed; }
    .user-edit-errors { color: #fca5a5; }
</style>
@endpush

@section('content')
<section class="site-page">
    <h1>Редагування користувача</h1>
    <p>Поточні ролі: {{ $user->roles->pluck('name')->join(', ') ?: '—' }}</p>

    @if ($errors->any())
        <ul class="user-edit-errors" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @php($selectedRoles = old('roles', session()->hasOldInput() ? [] : $assignedRoles))
    @php($selectedRoles = is_array($selectedRoles) ? $selectedRoles : [])
    @php($oldName = old('name', $user->name))
    @php($oldEmail = old('email', $user->email))
    <form class="user-edit-form" method="POST" action="{{ route('users.update', $user) }}">
        @csrf
        @method('PUT')
        <div>
            <label for="name">Ім’я</label>
            <input id="name" name="name" type="text" value="{{ is_string($oldName) ? $oldName : '' }}" maxlength="255" required autocomplete="name">
        </div>
        <div>
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ is_string($oldEmail) ? $oldEmail : '' }}" maxlength="255" required autocomplete="email">
        </div>
        <fieldset>
            <legend>Ролі</legend>
            @forelse ($roles as $role)
                <label class="user-role-option" for="role-{{ $role->id }}">
                    <input id="role-{{ $role->id }}" name="roles[]" type="checkbox" value="{{ $role->name }}" @checked(in_array($role->name, $selectedRoles, true))>
                    {{ $role->name }}
                </label>
            @empty
                <p>Доступних ролей немає.</p>
            @endforelse
        </fieldset>
        @if ((string) auth()->id() === (string) $user->getKey())
            <p>Роль admin має залишатися у вашого облікового запису.</p>
        @endif
        <div>
            <button class="site-button" type="submit">Зберегти зміни</button>
            <a href="{{ route('users.index') }}">До переліку користувачів</a>
        </div>
    </form>
</section>
@endsection
