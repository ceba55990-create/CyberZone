<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $users = User::query()
            ->select(['id', 'name', 'created_at'])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15);

        return view('users.index', compact('users'));
    }
}
