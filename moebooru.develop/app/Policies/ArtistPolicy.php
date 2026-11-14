<?php

namespace App\Policies;

use App\Models\Artist;
use App\Models\User;

/**
 * Права на художников (TZ_DEVELOPER.md 5.2, ADR-0018).
 */
class ArtistPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Artist $artist): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('artists.manage');
    }

    public function update(User $user, Artist $artist): bool
    {
        return $user->can('artists.manage');
    }

    public function delete(User $user, Artist $artist): bool
    {
        return $user->can('artists.manage');
    }
}
