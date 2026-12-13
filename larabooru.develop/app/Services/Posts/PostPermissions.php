<?php

namespace App\Services\Posts;

use App\Models\Comment;
use App\Models\Note;
use App\Models\Post;
use App\Models\User;

/**
 * Карта `can.*` для страницы поста (G6): одна точка, куда смотрят props
 * (`posts/Show`) и, при необходимости, API.
 */
final class PostPermissions
{
    /**
     * @return array<string, bool>
     */
    public function for(Post $post, ?User $user): array
    {
        return [
            'edit' => (bool) $user?->can('update', $post),
            'delete' => (bool) $user?->can('delete', $post),
            'vote' => (bool) $user?->can('vote', $post),
            'favorite' => (bool) $user?->can('favorite', $post),
            'flag' => (bool) $user?->can('flag', $post),
            'comment' => (bool) $user?->can('create', Comment::class),
            'add_note' => (bool) $user?->can('create', Note::class),
            'transfer_children' => (bool) $user?->can('transferChildren', $post)
                && $post->children()->exists(),
        ];
    }
}
