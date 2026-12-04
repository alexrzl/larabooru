<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Tag;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Целевой тег не должен быть защищённым (`tags.is_protected`, волна 13).
 *
 * Раньше защита проверялась только в одобрении (`ApproveTagAliasAction`,
 * `ApproveTagImplicationAction`), поэтому через API v1 и правку предложений её
 * можно было обойти: алиас/импликация создавались на защищённый тег, а
 * одобрение падало уже потом. Теперь отказ одинаков в web и API — 422 с
 * текстом `common.tag_protected`.
 */
final class TagNotProtected implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $tag = Tag::query()->find($value);

        if ($tag instanceof Tag && $tag->is_protected) {
            $fail(__('common.tag_protected'));
        }
    }
}
