<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Search\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Поиск пользователей для выбора получателя DMail (TZ_AI.md Фаза 7.10).
 *
 * Отдаёт только `id` и `name` (e-mail не раскрываем); исключает себя и тех,
 * кто отключил приём личных сообщений (`user_settings.receive_dmails = false`).
 */
final class UserSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $term = SearchTerm::clean($request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $rows = User::query()
            ->where(function (Builder $builder) use ($term): void {
                // handle — префиксом (как логин), ФИО — подстрокой (как раньше).
                $builder->where('handle', 'ilike', $term.'%')
                    ->orWhere('name', 'ilike', '%'.$term.'%');
            })
            ->whereDoesntHave('settings', fn (Builder $builder): Builder => $builder->where('receive_dmails', false))
            ->orderBy('handle')
            ->limit(11)
            ->get(['id', 'handle', 'name']);

        $selfId = $request->user()?->getKey();

        $candidates = $rows
            ->reject(static fn (User $user): bool => $user->id === $selfId)
            ->take(10)
            ->values()
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'handle' => (string) $user->handle,
                'name' => $user->name,
            ])
            ->all();

        // Отдельный флаг: пустая выдача из-за «это вы» — иначе непонятно, почему никого нет.
        $selfMatched = $selfId !== null
            && $rows->contains(static fn (User $user): bool => $user->id === $selfId);

        return response()->json([
            'data' => $candidates,
            'self_matched' => $selfMatched,
        ]);
    }
}
