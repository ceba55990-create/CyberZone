<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->with('roles')
            ->select(['id', 'name', 'created_at'])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15);

        return view('users.index', compact('users'));
    }

    public function edit(User $user): View
    {
        Gate::authorize('update', $user);

        $user->load('roles');
        $roles = Role::where('guard_name', 'web')->orderBy('name')->get();
        $assignedRoles = $user->roles->pluck('name')->all();

        return view('users.edit', compact('user', 'roles', 'assignedRoles'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'roles' => ['array'],
            'roles.*' => ['bail', 'string', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ], [
            'roles.array' => 'Ролі мають бути масивом.',
            'roles.*.string' => 'Оберіть коректну роль.',
            'roles.*.distinct' => 'Ролі не повинні повторюватися.',
            'roles.*.exists' => 'Обрана роль не існує.',
        ]);
        $roles = $validated['roles'] ?? [];

        if ((string) $request->user()->getAuthIdentifier() === (string) $user->getKey()
            && ! in_array('admin', $roles, true)) {
            throw ValidationException::withMessages([
                'roles' => 'Ви не можете зняти роль адміністратора із власного облікового запису.',
            ]);
        }

        DB::transaction(function () use ($user, $validated, $roles) {
            $user->fill(['name' => $validated['name'], 'email' => $validated['email']]);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
            $user->syncRoles($roles);
        });

        return redirect()->route('users.index')->with('success', 'Дані користувача оновлено.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);
        abort_if((string) $request->user()->getAuthIdentifier() === (string) $user->getKey(), 403);

        $user->delete();

        return redirect()->route('users.index')->with('success', 'Користувача видалено.');
    }
}
