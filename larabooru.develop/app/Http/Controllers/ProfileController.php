<?php

namespace App\Http\Controllers;

use App\Contracts\MediaStorage;
use App\Http\Requests\StoreTagSubscriptionRequest;
use App\Http\Requests\UpdateTagBlacklistRequest;
use App\Http\Requests\UpdateUserProfileRequest;
use App\Models\TagSubscription;
use App\Models\UserProfile;
use App\Services\Users\AvatarService;
use App\Support\Media\MediaUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Профиль пользователя (TZ_AI.md Фаза 7.2, props — docs/props-contract.md).
 *
 * Это личный кабинет: `/profile` (свои данные и статистика), правка био,
 * чёрный список тегов и подписки на поиски. Аватар сохраняется через
 * `AvatarService` (волна 17): квадратный кроп 256×256 WebP, старый файл
 * удаляется.
 */
final class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $user->loadMissing('profile');

        return Inertia::render('profile/Show', [
            'user' => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'handle' => (string) $user->handle,
                'email' => $user->email,
                'avatar' => MediaUrl::forPath($user->profile?->avatar_path),
                'bio' => $user->profile?->bio,
                'roles' => $user->getRoleNames()->all(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'stats' => [
                'posts' => $user->posts()->count(),
                'favorites' => $user->favorites()->count(),
                'comments' => $user->comments()->count(),
            ],
            'can' => ['update' => true],
        ]);
    }

    public function edit(Request $request): Response
    {
        $user = $request->user();
        $user->loadMissing('profile');

        return Inertia::render('profile/Edit', [
            'profile' => [
                'avatar' => MediaUrl::forPath($user->profile?->avatar_path),
                'bio' => $user->profile?->bio,
            ],
            'user' => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'handle' => (string) $user->handle,
                'email' => $user->email,
            ],
            'can' => ['update' => true],
        ]);
    }

    public function update(UpdateUserProfileRequest $request, MediaStorage $storage, AvatarService $avatars): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $profile = $user->profile()->firstOrNew(['user_id' => $user->getKey()]);
        $profile->bio = $data['bio'] ?? null;

        // Публичный handle (ADR-0023): меняется отдельно от профиля.
        if (isset($data['handle']) && is_string($data['handle']) && $data['handle'] !== '') {
            $user->forceFill(['handle' => $data['handle']])->save();
        }

        // Удаление аватара: возвращаемся к иконке пользователя по умолчанию.
        if ($request->boolean('remove_avatar') && $profile->avatar_path !== null) {
            $this->forgetAvatarFile($storage, $profile, $profile->avatar_path);

            $profile->avatar_path = null;
        }

        $file = $request->file('avatar');

        if ($file instanceof UploadedFile) {
            try {
                $path = $avatars->store($file);
            } catch (Throwable $exception) {
                // Битый файл/сбой Imagick — ошибка поля, а не 500.
                // Причину пишем в лог: иначе 422 будет без следа.
                report($exception);

                throw ValidationException::withMessages([
                    'avatar' => __('common.avatar_failed'),
                ]);
            }

            $previous = $profile->avatar_path;
            $profile->avatar_path = $path;

            if ($previous !== null && $previous !== $path) {
                $this->forgetAvatarFile($storage, $profile, $previous);
            }
        }

        $profile->save();

        return back()->with('success', __('common.saved'));
    }

    public function blacklist(Request $request): Response
    {
        $row = $request->user()->blacklistedTags()->first();

        return Inertia::render('profile/Blacklist', [
            'tags' => $row->tags ?? [],
            'can' => ['update' => true],
        ]);
    }

    public function updateBlacklist(UpdateTagBlacklistRequest $request): RedirectResponse
    {
        $tags = $this->tagList((string) ($request->validated()['tags'] ?? ''));

        $request->user()->blacklistedTags()->updateOrCreate(
            ['user_id' => $request->user()->getKey()],
            ['tags' => $tags],
        );

        return back()->with('success', __('common.saved'));
    }

    public function subscriptions(Request $request): Response
    {
        return Inertia::render('profile/Subscriptions', [
            'subscriptions' => $request->user()->tagSubscriptions()
                ->orderByDesc('id')
                ->get()
                ->map(static fn (TagSubscription $subscription): array => [
                    'id' => $subscription->id,
                    'name' => $subscription->name,
                    'tag_query' => $subscription->tag_query,
                    'is_visible_on_profile' => (bool) $subscription->is_visible_on_profile,
                ])
                ->all(),
            'can' => ['update' => true],
        ]);
    }

    public function storeSubscription(StoreTagSubscriptionRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $request->user()->tagSubscriptions()->create([
            'name' => (string) $data['name'],
            'tag_query' => (string) $data['tag_query'],
            'is_visible_on_profile' => (bool) ($data['is_visible_on_profile'] ?? false),
        ]);

        return back()->with('success', __('common.saved'));
    }

    public function destroySubscription(Request $request, TagSubscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()?->getKey(), 403);

        $subscription->delete();

        return back()->with('success', __('common.deleted'));
    }

    /**
     * Удаляет файл аватара, если на него больше никто не ссылается.
     *
     * Имя файла — MD5 содержимого (`avatars/{md5}.webp`), поэтому один и тот
     * же файл может быть у нескольких профилей. Удалять его при смене аватара
     * можно только тогда, когда других ссылок нет.
     */
    private function forgetAvatarFile(MediaStorage $storage, UserProfile $profile, string $path): void
    {
        $shared = UserProfile::query()
            ->where('avatar_path', $path)
            ->whereKeyNot($profile->getKey())
            ->exists();

        if ($shared || ! $storage->exists($path)) {
            return;
        }

        $storage->disk()->delete($path);
    }

    /**
     * @return list<string>
     */
    private function tagList(string $raw): array
    {
        $tags = preg_split('/\s+/', trim(mb_strtolower($raw))) ?: [];

        return array_values(array_unique(array_filter(
            array_map(static fn (string $tag): string => trim($tag), $tags),
            static fn (string $tag): bool => $tag !== '',
        )));
    }
}
