<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use App\Models\Dmail;
use App\Models\TagCategoryColor;
use App\Services\Search\PostSearchService;
use App\Services\Tags\SidebarTagsBuilder;
use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // D3 ревью 2026-11-28: версия выкладки видна в подвале — стейл-образ
            // (старый код в контейнере) замечается сразу, а не по багу.
            'version' => (string) config('app.version', 'dev'),
            'auth' => [
                'user' => $this->currentUser($request),
            ],
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
                'info' => fn (): ?string => $request->session()->get('info'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // B2: шапка не должна задерживать первый рендер — уведомления и
            // счётчик ЛС приходят отдельным отложенным запросом (`defer`).
            'notifications' => Inertia::defer(fn (): array => $this->notifications($request), 'header'),
            'dmails' => Inertia::defer(fn (): array => ['unread' => $this->unreadDmails($request)], 'header'),
            // Цвета групп тегов: категория => HEX, для бейджей TagPill.
            // Кэш навсегда: меняются только из админки (модель сбрасывает кэш).
            'tagColors' => fn (): array => Cache::rememberForever('tag_colors', static fn (): array => TagCategoryColor::query()
                ->pluck('color', 'category')
                ->all()),
            // Сайдбар: глобальный блок «популярные теги» (виден на любой странице).
            'sidebarTagsGlobal' => fn (): array => $this->sidebarTagsGlobal($request),
            'locale' => app()->getLocale(),
            // G2 ревью 2026-12-12: словарь не пересылается на каждом Inertia-визите —
            // Inertia 3 отдаёт once-проп один раз, клиент кэширует его сам.
            'translations' => Inertia::once(fn (): array => $this->translations(app()->getLocale())),
            // Внешняя аналитика (ФАЗА 8.4): скрипт подключается только в prod
            // и только если включено конфигом.
            'analytics' => [
                'enabled' => (bool) config('analytics.external.enabled') && app()->isProduction(),
                'provider' => (string) config('analytics.external.provider'),
                'url' => (string) config('analytics.external.url'),
                'domain' => (string) config('analytics.external.domain'),
                // С15 пост-ревью 2026-11-23: SRI и allowlist хостов для внешнего скрипта.
                'integrity' => (string) config('analytics.external.integrity'),
                'allowed_hosts' => (array) config('analytics.external.allowed_hosts'),
            ],
        ];
    }

    /**
     * Блок «популярные теги» для сайдбара: включается настройкой `sidebar_tags_popular`.
     *
     * Сами данные и счётчики (гостю — `safe_post_count`) считает
     * `SidebarTagsBuilder` — тот же сервис, что и для тегов страницы (4.5).
     *
     * @return array{popular: list<array<string, mixed>>, show_popular: bool}
     */
    protected function sidebarTagsGlobal(Request $request): array
    {
        // На странице поста блок «Популярные теги» скрыт (согласовано 2026-11-27).
        if ($request->routeIs('posts.show') || ! AppSetting::bool('sidebar_tags_popular', false)) {
            return ['popular' => [], 'show_popular' => false];
        }

        return [
            'popular' => app(SidebarTagsBuilder::class)->popular(
                app(PostSearchService::class)->parseTagList((string) $request->query('tags', '')),
                $request->user(),
            ),
            'show_popular' => true,
        ];
    }

    /**
     * Уведомления шапки: число непрочитанных и последние 10 (колокольчик).
     *
     * @return array{unread: int, items: list<array{id: string, data: array<array-key, mixed>, read_at: string|null, created_at: string|null}>}
     */
    protected function notifications(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return ['unread' => 0, 'items' => []];
        }

        /** @var list<array{id: string, data: array<array-key, mixed>, read_at: string|null, created_at: string|null}> $items */
        $items = $user->notifications()
            ->limit(10)
            ->get()
            ->map(static fn ($notification): array => [
                'id' => (string) $notification->id,
                'data' => $notification->data,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ])
            ->all();

        return [
            'unread' => $user->unreadNotifications()->count(),
            'items' => $items,
        ];
    }

    /**
     * Непрочитанные личные сообщения — бейдж у пункта «Личные сообщения».
     */
    protected function unreadDmails(Request $request): int
    {
        $user = $request->user();

        if ($user === null) {
            return 0;
        }

        return Dmail::query()
            ->where('to_id', $user->getKey())
            ->where('has_seen', false)
            ->count();
    }

    /**
     * Минимальный срез пользователя для фронтенда (TZ_DEVELOPER.md 10.2,
     * расширено полями email/avatar для UI starter kit — 2026-11-14).
     *
     * @return array{id: int, name: string, handle: string, email: string, avatar: ?string, permissions: list<string>, roles: list<string>}|null
     */
    protected function currentUser(Request $request): ?array
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        return [
            'id' => (int) $user->getKey(),
            'name' => (string) $user->name,
            // Публичный идентификатор (ADR-0023): поиск получателя, упоминания, ссылки.
            'handle' => (string) $user->handle,
            'email' => (string) $user->email,
            // Аватар из `user_profiles.avatar_path` (загрузка — в профиле).
            // Пока файла нет, фронт показывает иконку пользователя.
            // Запрашиваем колонку напрямую: `$user->profile` может быть закэширован
            // с пустым аватаром после смены профиля (тест/быстрый PATCH+GET).
            'avatar' => MediaUrl::forPath(
                $user->profile()->value('avatar_path'),
            ),
            'permissions' => array_values(array_map(strval(...), $user->getAllPermissions()->pluck('name')->all())),
            'roles' => array_values(array_map(strval(...), $user->getRoleNames()->all())),
        ];
    }

    /**
     * Плоский словарь переводов текущей локали: `['common.welcome' => 'Добро пожаловать']`.
     *
     * Отсутствующие в текущей локали ключи подставляются из fallback-локали
     * (TZ_DEVELOPER.md 10.2, TZ_AI 1.3). Значения из lang/{locale}/*.php.
     *
     * Кэшируется навсегда (B2): словарь читается с диска и раскладывается в
     * сотни ключей на каждом запросе. Ключ включает отпечаток файлов `lang/`
     * (имена + mtime), поэтому после правки перевода или деплоя кэш
     * пересобирается сам — без `cache:clear`.
     *
     * @return array<string, string>
     */
    protected function translations(string $locale): array
    {
        $key = 'translations:'.$locale.':'.$this->translationsVersion();

        /** @var array<string, string> $translations */
        $translations = Cache::rememberForever($key, fn (): array => [
            ...$this->loadTranslations((string) config('app.fallback_locale', 'en')),
            ...$this->loadTranslations($locale),
        ]);

        return $translations;
    }

    /** Отпечаток каталога `lang/`: имена файлов + mtime (дешёвое чтение метаданных). */
    protected function translationsVersion(): string
    {
        $parts = [];

        foreach ([lang_path((string) config('app.fallback_locale', 'en')), lang_path(app()->getLocale())] as $path) {
            if (! is_dir($path)) {
                continue;
            }

            foreach (File::files($path) as $file) {
                $parts[] = $file->getFilename().':'.$file->getMTime();
            }
        }

        return md5(implode('|', $parts));
    }

    /**
     * @return array<string, string>
     */
    protected function loadTranslations(string $locale): array
    {
        $path = lang_path($locale);

        if (! is_dir($path)) {
            return [];
        }

        $translations = [];

        foreach (File::files($path) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $lines = require $file->getPathname();

            if (! is_array($lines)) {
                continue;
            }

            foreach (Arr::dot($lines) as $key => $value) {
                if (is_string($value)) {
                    $translations[$file->getFilenameWithoutExtension().'.'.$key] = $value;
                }
            }
        }

        return $translations;
    }
}
