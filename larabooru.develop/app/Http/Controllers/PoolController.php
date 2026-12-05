<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePoolRequest;
use App\Http\Requests\UpdatePoolRequest;
use App\Http\Resources\JsonApi\PoolResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Models\Pool;
use App\Models\Post;
use App\Support\Inertia\PaginationProps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Пулы (TZ_AI.md Фаза 7.8, props `Pools/Show` — docs/props-contract.md 10.3).
 *
 * Видимость: публичные + свои; стафф видит все (PoolsPolicy::view).
 * Состав пула — `PoolPostController`, порядок — `pool_post.sequence`.
 */
final class PoolController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isStaff = $user !== null && $user->hasAnyRole(['moderator', 'admin']);

        $pools = Pool::query()
            ->when(! $isStaff, function (Builder $builder) use ($user): void {
                $builder->where(function (Builder $inner) use ($user): void {
                    $inner->where('is_public', true);

                    if ($user !== null) {
                        $inner->orWhere('user_id', $user->getKey());
                    }
                });
            })
            ->with('creator')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('pools/Index', [
            'pools' => PaginationProps::wrap($pools, PoolResource::class),
            'can' => ['create' => (bool) $user?->can('create', Pool::class)],
        ]);
    }

    #[Authorize('view', 'pool')]
    public function show(Pool $pool): Response
    {
        $pool->load('creator');

        $user = request()->user();
        $isStaff = $user !== null && $user->hasAnyRole(['moderator', 'admin']);

        // Волна 23: детям в пуле нужен признак «есть дочерние в этом пуле»
        // для диалога удаления (новый родитель / убрать с дочерними).
        $poolPosts = $pool->posts()
            ->visibleTo($user)
            ->with('user')
            ->withCardRelations($user)
            ->with(['children' => fn ($query) => $query
                ->select('id', 'ulid', 'parent_id')
                ->visibleTo($user)])
            // Родитель грузится целиком: `PostPolicy::view()` читает
            // rating/status/visibility/user_id/deleted_at. Частичная выборка
            // ломала политику (в local — MissingAttributeException, в prod —
            // ложный «родитель вне пула»).
            ->with('parent')
            ->get();

        $poolPostIds = $poolPosts
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $items = $poolPosts->map(function (Post $post) use ($poolPostIds, $user): array {
            $item = (new PostResource($post))->resolve();

            $item['children_in_pool'] = $post->children
                ->filter(static fn (Post $child): bool => in_array((int) $child->getKey(), $poolPostIds, true))
                ->map(static fn (Post $child): array => [
                    'id' => (int) $child->getKey(),
                    'ulid' => (string) $child->ulid,
                ])
                ->values()
                ->all();

            // Волна 25: бейдж «вариант / родитель вне пула». Скрытого родителя
            // не раскрываем — ни ULID, ни факт членства в пуле.
            $parent = $post->parent;
            $parentVisible = $parent instanceof Post
                && Gate::forUser($user)->allows('view', $parent);

            $item['is_variant'] = $post->parent_id !== null;
            $item['parent_ulid'] = $parentVisible ? (string) $parent->ulid : null;
            $item['parent_in_pool'] = $parentVisible
                && in_array((int) $parent->getKey(), $poolPostIds, true);

            return $item;
        })->all();

        return Inertia::render('pools/Show', [
            'pool' => (new PoolResource($pool))->resolve(),
            // Состав пула подчиняется видимости постов (Д3 пост-ревью): иначе
            // приватный пост утекал бы вместе с публичным пулом.
            'posts' => $items,
            'can' => [
                'update' => (bool) $user?->can('update', $pool),
                'delete' => (bool) $user?->can('delete', $pool),
                'add_post' => (bool) $user?->can('update', $pool),
                // Переназначение родителя меняет посты глобально — только стафф
                // (в вебе мастер удаления поста тоже доступен только ему).
                'reparent' => $isStaff,
            ],
        ]);
    }

    /**
     * Формы создания и редактирования — модальные (согласовано 2026-11-26).
     * Старые страницы оставлены как редиректы: ссылки не ломаются, а окно
     * открывается поверх списка/страницы пула через `?modal=create|edit`.
     */
    public function create(): RedirectResponse
    {
        return redirect()->route('pools.index', ['modal' => 'create']);
    }

    #[Authorize('create', Pool::class)]
    public function store(StorePoolRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $pool = Pool::query()->create([
            'name' => (string) $data['name'],
            'description' => $data['description'] ?? null,
            'is_public' => (bool) ($data['is_public'] ?? true),
            'user_id' => $request->user()?->getKey(),
        ]);

        return redirect()->route('pools.show', $pool)->with('success', __('common.saved'));
    }

    #[Authorize('update', 'pool')]
    public function edit(Pool $pool): RedirectResponse
    {
        return redirect()->route('pools.show', ['pool' => $pool->ulid, 'modal' => 'edit']);
    }

    #[Authorize('update', 'pool')]
    public function update(UpdatePoolRequest $request, Pool $pool): RedirectResponse
    {
        $pool->update($request->validated());

        return redirect()->route('pools.show', $pool)->with('success', __('common.saved'));
    }

    #[Authorize('delete', 'pool')]
    public function destroy(Pool $pool): RedirectResponse
    {
        $pool->delete();

        return redirect()->route('pools.index')->with('success', __('common.deleted'));
    }
}
