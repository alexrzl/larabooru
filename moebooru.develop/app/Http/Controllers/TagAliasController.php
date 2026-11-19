<?php

namespace App\Http\Controllers;

use App\Actions\Tags\ApproveTagAliasAction;
use App\Http\Requests\StoreTagAliasRequest;
use App\Http\Resources\JsonApi\TagAliasResource;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Алиасы тегов (TZ_AI.md Фаза 7.4, props `Tags/Aliases`).
 *
 * Просмотр — стафф (`TagAliasPolicy::viewAny`), предложение — любой авторизованный
 * (`create`), утверждение — слияние тегов через `ApproveTagAliasAction` (Фаза 6).
 */
final class TagAliasController extends Controller
{
    private const PER_PAGE = 50;

    #[Authorize('viewAny', TagAlias::class)]
    public function index(Request $request): Response
    {
        $aliases = TagAlias::query()
            ->with(['alias', 'creator'])
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('tags/Aliases', [
            'aliases' => PaginationProps::wrap($aliases, TagAliasResource::class),
            // Справочник для формы: наиболее населённые теги (id + name), чтобы
            // можно было указать цель без отдельного поиска по имени.
            'tagOptions' => Tag::query()
                ->orderByDesc('post_count')
                ->limit(200)
                ->get(['id', 'name'])
                ->map(static fn (Tag $tag): array => ['id' => $tag->id, 'name' => $tag->name])
                ->all(),
            'can' => [
                'create' => (bool) $request->user()?->can('create', TagAlias::class),
                // По праву, а не по роли: страницу могут открывать и авторы предложений.
                'approve' => (bool) $request->user()?->can('tags.alias.approve'),
            ],
        ]);
    }

    #[Authorize('create', TagAlias::class)]
    public function store(StoreTagAliasRequest $request): RedirectResponse
    {
        $data = $request->validated();

        TagAlias::query()->create([
            'name' => (string) $data['name'],
            'alias_id' => (int) $data['alias_id'],
            'reason' => $data['reason'] ?? null,
            'creator_id' => $request->user()?->getKey(),
            'is_pending' => true,
        ]);

        return back()->with('success', __('common.alias_created'));
    }

    #[Authorize('approve', 'alias')]
    public function approve(TagAlias $alias, ApproveTagAliasAction $action): RedirectResponse
    {
        $action->execute(request()->user(), $alias);

        return back()->with('success', __('common.saved'));
    }

    #[Authorize('delete', 'alias')]
    public function destroy(TagAlias $alias): RedirectResponse
    {
        $alias->delete();

        return back()->with('success', __('common.deleted'));
    }
}
