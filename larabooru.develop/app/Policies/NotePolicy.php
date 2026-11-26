<?php

namespace App\Policies;

use App\Models\Note;
use App\Models\Post;
use App\Models\User;
use App\Policies\Concerns\ChecksRoles;

/**
 * Права на заметки (TZ_DEVELOPER.md 5.2, ADR-0018).
 */
class NotePolicy
{
    use ChecksRoles;

    /**
     * Заметка живёт на посте, поэтому её видимость не шире видимости поста
     * (Д3/С9 пост-ревью 2026-11-23: версии заметок приватного поста отдавались
     * по прямой ссылке).
     */
    public function view(?User $user, Note $note): bool
    {
        if (! $note->is_active && ! $this->isStaff($user)) {
            return false;
        }

        $post = $note->post;

        if (! $post instanceof Post) {
            return true;
        }

        return app(PostPolicy::class)->view($user, $post);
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
