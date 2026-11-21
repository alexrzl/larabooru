<?php

namespace App\Http\Controllers;

use App\Models\User;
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
        $term = str_replace(['%', '_'], '', trim((string) $request->query('q', '')));

        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $users = User::query()
            ->when($request->user() !== null, fn (Builder $builder): Builder => $builder->whereKeyNot($request->user()->getKey()))
            ->where('name', 'ilike', '%'.$term.'%')
            ->whereDoesntHave('settings', fn (Builder $builder): Builder => $builder->where('receive_dmails', false))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name'])
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->all();

        return response()->json(['data' => $users]);
    }
}
