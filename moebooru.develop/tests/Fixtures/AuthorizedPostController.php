<?php

namespace Tests\Fixtures;

use App\Models\Post;
use Illuminate\Routing\Attributes\Controllers\Authorize;

/**
 * Фикстура для проверки атрибута `#[Authorize]` (docs/dev-phase-02.md 2.2).
 */
class AuthorizedPostController
{
    #[Authorize('update', 'post')]
    public function update(Post $post): string
    {
        return 'ok';
    }
}
