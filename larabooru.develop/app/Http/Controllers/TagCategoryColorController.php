<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\TagCategoryColor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Цвета групп тегов: только администратор.
 *
 * Цвет хранится по категории (`general`, `artist`, `copyright`, `character`,
 * `meta`) и применяется к бейджам всех тегов этой группы.
 */
final class TagCategoryColorController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin') ?? false, 403);

        $categories = [
            Tag::CATEGORY_GENERAL,
            Tag::CATEGORY_ARTIST,
            Tag::CATEGORY_COPYRIGHT,
            Tag::CATEGORY_CHARACTER,
            Tag::CATEGORY_META,
        ];

        $data = $request->validate([
            'colors' => ['required', 'array'],
            'colors.*' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        foreach ($data['colors'] as $category => $color) {
            if (! in_array($category, $categories, true)) {
                continue;
            }

            if ($color === null || $color === '') {
                TagCategoryColor::query()->whereKey($category)->delete();

                continue;
            }

            TagCategoryColor::query()->updateOrCreate(
                ['category' => $category],
                ['color' => strtoupper((string) $color)],
            );
        }

        return back()->with('success', __('common.saved'));
    }
}
