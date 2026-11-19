<?php

namespace App\Http\Controllers;

use App\Actions\Tags\ApproveTagImplicationAction;
use App\Http\Requests\StoreTagImplicationRequest;
use App\Http\Resources\JsonApi\TagImplicationResource;
use App\Models\Tag;
use App\Models\TagImplication;
use App\Support\Inertia\PaginationProps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Импликации тегов (TZ_AI.md Фаза 7.4, props `Tags/Implications`).
 *
 * Утверждение — проставление `consequent` всем постам с `predicate`
 * (`ApproveTagImplicationAction`, Фаза 6; псевдокод — docs/pseudocode/Tags).
 */
final class TagImplicationController extends Controller
{
    private const PER_PAGE = 50;

    #[Authorize('viewAny', TagImplication::class)]
    public function index(Request $request): Response
    {
        $implications = TagImplication::query()
            ->with(['predicate', 'consequent'])
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('tags/Implications', [
            'implications' => PaginationProps::wrap($implications, TagImplicationResource::class),
            // Справочник для формы (id + name) — те же 200 самых населённых тегов.
            'tagOptions' => Tag::query()
                ->orderByDesc('post_count')
                ->limit(200)
                ->get(['id', 'name'])
                ->map(static fn (Tag $tag): array => ['id' => $tag->id, 'name' => $tag->name])
                ->all(),
            'can' => [
                'create' => (bool) $request->user()?->can('create', TagImplication::class),
                'approve' => (bool) $request->user()?->can('tags.implication.approve'),
            ],
        ]);
    }

    #[Authorize('create', TagImplication::class)]
    public function store(StoreTagImplicationRequest $request): RedirectResponse
    {
        $data = $request->validated();

        TagImplication::query()->create([
            'predicate_id' => (int) $data['predicate_id'],
            'consequent_id' => (int) $data['consequent_id'],
            'reason' => $data['reason'] ?? null,
            'creator_id' => $request->user()?->getKey(),
            'is_pending' => true,
        ]);

        return back()->with('success', __('common.implication_created'));
    }

    #[Authorize('approve', 'implication')]
    public function approve(TagImplication $implication, ApproveTagImplicationAction $action): RedirectResponse
    {
        $action->execute(request()->user(), $implication);

        return back()->with('success', __('common.saved'));
    }

    #[Authorize('delete', 'implication')]
    public function destroy(TagImplication $implication): RedirectResponse
    {
        $implication->delete();

        return back()->with('success', __('common.deleted'));
    }
}
