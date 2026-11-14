<?php

namespace App\Policies;

use App\Models\Note;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на заметки (TZ_DEVELOPER.md 5.2, ADR-0018).
 */
class NotePolicy
{
    use ChecksRoles;

    public function view(?User $user, Note $note): bool
    {
        return $note->is_active || $this->isStaff($user);
    }

    public function create(User $user): bool
    {
        return $user->can('notes.create');
    }

    public function update(User $user, Note $note): bool
    {
        return $user->can('notes.update')
            && ($note->user_id === $user->id || $this->isStaff($user));
    }

    public function delete(User $user, Note $note): bool
    {
        return $user->can('notes.delete')
            && ($note->user_id === $user->id || $this->isStaff($user));
    }

    public function moderate(User $user, Note $note): bool
    {
        return $user->can('notes.moderate');
    }
}
