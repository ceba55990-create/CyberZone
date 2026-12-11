<?php

namespace App\Policies;

use App\Models\Blog;
use App\Models\User;

class BlogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['author', 'admin']);
    }

    public function create(User $user): bool
    {
        return $user->can('createPost');
    }

    public function update(User $user, Blog $blog): bool
    {
        return $user->can('updatePost')
            || ($user->can('updateOwnPost')
                && $blog->user_id !== null
                && $user->getAuthIdentifier() !== null
                && (string) $blog->user_id === (string) $user->getAuthIdentifier());
    }

    public function delete(User $user, Blog $blog): bool
    {
        return $user->hasRole('admin');
    }
}
