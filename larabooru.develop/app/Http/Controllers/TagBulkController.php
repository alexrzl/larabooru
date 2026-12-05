<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkUpdateTagsRequest;
use App\Models\User;
use App\Services\Tags\TagBulkService;
use Illuminate\Http\RedirectResponse;

/**
 * Массовая операция над тегами (волна 15, `TODO.md`).
 *
 * Доступ — `tags.manage` (проверка в `BulkUpdateTagsRequest`). Защищённые теги
 * отклоняют всю пачку 422 (`TagBulkService`); успех — флеш с числом
 * изменённых тегов, а при нуле — «изменений нет».
 */
final class TagBulkController extends Controller
{
    public function __invoke(BulkUpdateTagsRequest $request, TagBulkService $bulk): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validated();

        $ids = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $data['ids'],
        ));

        $applied = $bulk->execute(
            $user,
            $ids,
            (string) $data['action'],
            isset($data['category']) ? (string) $data['category'] : null,
        );

        return back()->with(
            'success',
            $applied > 0
                ? __('tags.bulk_applied', ['count' => $applied])
                : __('tags.bulk_nothing'),
        );
    }
}
