<?php

namespace App\Http\Controllers;

use App\Http\Resources\JsonApi\AdminUserResource;
use App\Http\Resources\JsonApi\BanResource;
use App\Models\ModerationAction;
use App\Models\User;
use App\Support\Inertia\PaginationProps;
use App\Support\Search\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Пользователи в админке (AI-Фаза 7.11, props — docs/props-contract.md).
 *
 * Доступ — право `users.view` (`UserPolicy::viewAny`), смена роли — `users.role.update`.
 */
final class AdminUserController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('users.view'), 403);

        $search = SearchTerm::clean($request->query('search', ''));

        $users = User::query()
            ->with(['roles', 'profile', 'bans'])
            ->when($search !== '', function (Builder $builder) use ($search): void {
                $builder->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'ilike', '%'.$search.'%')
                        ->orWhere('handle', 'ilike', $search.'%')
                        ->orWhere('email', 'ilike', '%'.$search.'%');
                });
            })
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/users/Index', [
            'users' => PaginationProps::wrap($users, AdminUserResource::class),
            'filters' => ['search' => $search],
            'roles' => ['user', 'moderator', 'admin'],
            'can' => [
                'ban' => (bool) $request->user()->can('users.ban'),
                'update_role' => (bool) $request->user()->can('users.role.update'),
            ],
        ]);
    }

    #[Authorize('view', 'user')]
    public function show(User $user): Response
    {
        $user->load(['roles', 'profile', 'bans.bannedBy']);

        return Inertia::render('admin/users/Show', [
            'user' => (new AdminUserResource($user))->resolve(),
            'bans' => BanResource::collection($user->bans->sortByDesc('id'))->resolve(),
            'roles' => ['user', 'moderator', 'admin'],
            'can' => [
                'ban' => (bool) request()->user()?->can('users.ban'),
                'update_role' => (bool) request()->user()?->can('users.role.update'),
            ],
        ]);
    }

    #[Authorize('updateRole', 'user')]
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['user', 'moderator', 'admin'])],
        ]);

        $previous = $user->getRoleNames()->all();
        $user->syncRoles([$data['role']]);

        // Аудит админских действий (ТЗ 9.5).
        ModerationAction::query()->create([
            'actor_id' => $request->user()?->getKey(),
            'action' => 'role_update',
            'subject_type' => 'users',
            'subject_id' => $user->getKey(),
            'reason' => null,
            'metadata' => ['role' => (string) $data['role'], 'previous' => $previous],
        ]);

        return back()->with('success', __('common.saved'));
    }
}
