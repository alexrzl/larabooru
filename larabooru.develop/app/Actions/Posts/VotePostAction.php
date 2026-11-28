<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\PostVote;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Голос за пост (TZ_DEVELOPER.md 6.1, AI-Фаза 6).
 *
 * Правила: нельзя голосовать за свой пост, нельзя голосовать дважды
 * (уникальный индекс `post_votes(user_id, post_id)` — вторая линия защиты),
 * голосовать можно только за активный пост. Пересчёт `posts.score` и broadcast
 * `PostScoreChanged` делает `PostVoteObserver`, здесь их дублировать нельзя.
 * Отзыв голоса — `remove()` (маршрут `DELETE /posts/{post}/vote`).
 *
 * B5 (ревью 2026-11-28): смена знака («+» на «−») удаляет старый голос и
 * создаёт новый. Оба шага идут в одной транзакции: иначе ошибка `create`
 * оставляла пользователя без голоса. Обсервер пересчитывает `posts.score`
 * дважды (после delete и после create), но оба пересчёта попадают в ту же
 * транзакцию и коммитятся вместе — наружу уходит только итоговое значение.
 */
final class VotePostAction
{
    public function execute(User $user, Post $post, int $score): PostVote
    {
        if ((int) $post->user_id === (int) $user->getKey()) {
            throw ValidationException::withMessages(['score' => __('common.vote_own_post')]);
        }

        if ($post->status !== Post::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['score' => __('common.vote_unavailable')]);
        }

        $existing = $post->votes()->where('user_id', $user->getKey())->first();

        // Повторный голос в ту же сторону — ошибка, а смена «+» на «−»
        // (и наоборот) разрешена: удаляем прежний голос и создаём новый.
        // Удаление/создание модели (а не массовые запросы) нужны, чтобы
        // отработал `PostVoteObserver` и `posts.score` пересчитался.
        if ($existing !== null && (int) $existing->score === $score) {
            throw ValidationException::withMessages(['score' => __('common.vote_already')]);
        }

        try {
            return DB::transaction(function () use ($post, $user, $score, $existing): PostVote {
                $existing?->delete();

                return $post->votes()->create([
                    'user_id' => $user->getKey(),
                    'score' => $score,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Гонка двух вкладок: уникальный индекс — последняя линия защиты,
            // транзакция откатывает удаление и создание целиком.
            throw ValidationException::withMessages(['score' => __('common.vote_already')]);
        }
    }

    /**
     * @return bool был ли голос (false — голоса не было, отзыв не нужен)
     */
    public function remove(User $user, Post $post): bool
    {
        // Удаляем моделью, а не массовым `delete()`: иначе не сработает
        // `PostVoteObserver::deleted()` и `posts.score` останется старым.
        $vote = $post->votes()->where('user_id', $user->getKey())->first();

        if ($vote === null) {
            return false;
        }

        $vote->delete();

        return true;
    }
}
