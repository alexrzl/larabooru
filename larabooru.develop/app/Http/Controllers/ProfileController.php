<?php

namespace App\Http\Controllers;

use App\Contracts\MediaStorage;
use App\Http\Requests\StoreTagSubscriptionRequest;
use App\Http\Requests\UpdateTagBlacklistRequest;
use App\Http\Requests\UpdateUserProfileRequest;
use App\Models\TagSubscription;
use App\Support\Media\MediaUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Профиль пользователя (TZ_AI.md Фаза 7.2, props — docs/props-contract.md).
 *
 * Это личный кабинет: `/profile` (свои данные и статистика), правка био,
 * чёрный список тегов и подписки на поиски. Аватар не загружается здесь —
 * это медиа-обработка (Фаза 6/10), на странице отдаётся текущее значение.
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

    public function update(UpdateUserProfileRequest $request, MediaStorage $storage): RedirectResponse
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
            if ($storage->exists($profile->avatar_path)) {
                $storage->disk()->delete($profile->avatar_path);
            }

            $profile->avatar_path = null;
        }

        $file = $request->file('avatar');

        if ($file instanceof UploadedFile) {
            $extension = strtolower($file->getClientOriginalExtension());
            $hash = (string) md5_file((string) $file->getRealPath());
            $name = $hash.'.'.$extension;

            // Файл кладём как есть: ресайз/конвертация — медиа-обработка (Фаза 6/10).
            $file->storeAs('avatars', $name, ['disk' => (string) config('media.disk', 'media')]);

            $previous = $profile->avatar_path;
            $profile->avatar_path = 'avatars/'.$name;

            if ($previous !== null && $previous !== $profile->avatar_path && $storage->exists($previous)) {
                $storage->disk()->delete($previous);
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
