<?php

namespace App\Providers;

use App\Contracts\MediaStorage;
use App\Events\CommentPosted;
use App\Events\PostStatusChanged;
use App\Events\PostTagsUpdated;
use App\Listeners\InvalidateRelatedTagsCache;
use App\Listeners\RecordAnalyticsEventListener;
use App\Mail\Transport\FileTransport;
use App\Models\Artist;
use App\Models\Comment;
use App\Models\Dmail;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\Pool;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Services\Analytics\AnalyticsBuffer;
use App\Services\Analytics\AnalyticsBufferContract;
use App\Services\Media\LocalMediaStorage;
use App\Support\Security\PasswordPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Карта полиморфных связей: в БД хранятся имена таблиц, а не FQCN классов
     * (см. `histories.group_by_table`, `moderation_actions.subject_type`).
     *
     * @var array<string, class-string>
     */
    private const MORPH_MAP = [
        'posts' => Post::class,
        'comments' => Comment::class,
        'tags' => Tag::class,
        'notes' => Note::class,
        'pools' => Pool::class,
        'artists' => Artist::class,
        'users' => User::class,
        'dmails' => Dmail::class,
        'forum_topics' => ForumTopic::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Хранилище медиа (TZ_DEVELOPER.md 3.3): локальный диск; S3 — замена по контракту.
        $this->app->bind(MediaStorage::class, fn (): LocalMediaStorage => new LocalMediaStorage(
            (string) config('media.disk', 'media'),
        ));

        // G3 ревью 2026-12-12: буфер аналитики — интерфейс, реализация в Redis.
        $this->app->bind(AnalyticsBufferContract::class, AnalyticsBuffer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        // Авторизованного гостя со страниц входа/регистрации ведём домой, а не
        // на `/dashboard`: он доступен только стаффу и давал обычному юзеру 403.
        RedirectIfAuthenticated::redirectUsing(static fn (): string => '/');
        $this->configureMorphMap();
        $this->configureEvents();
        $this->configureRateLimiting();
        $this->configureMailTransport();
        $this->configureUrls();
    }

    /**
     * Абсолютные ссылки строятся от `APP_URL` (С3 пост-ревью): вместе с
     * `trustHosts()` это исключает отравление ссылок сброса пароля и подтверждения
     * e-mail через подменённый заголовок Host.
     *
     * Исключение — генерация TypeScript-маршрутов Wayfinder (`wayfinder:generate`):
     * там абсолютный URL с `APP_URL` зашивается в JS-бандл на этапе сборки образа,
     * и формы уходят на собранный хост (например, `localhost:8000`), а не на тот,
     * где стенд реально открыт (порт/хост prod). Для генерации оставляем
     * относительные пути — браузер подставит текущий origin. Runtime (web и
     * очереди) по-прежнему получает `APP_URL`.
     */
    protected function configureUrls(): void
    {
        if ($this->isWayfinderGeneration()) {
            return;
        }

        $url = (string) config('app.url');

        if ($url !== '') {
            URL::forceRootUrl($url);
        }
    }

    /**
     * Идёт ли консольная генерация TypeScript-маршрутов Wayfinder.
     */
    protected function isWayfinderGeneration(): bool
    {
        if (! $this->app->runningInConsole()) {
            return false;
        }

        $argv = $_SERVER['argv'] ?? [];

        return is_array($argv) && in_array('wayfinder:generate', $argv, true);
    }

    /**
     * Файловая «ловушка» писем вместо отправки (как заглушка OpenServer).
     *
     * Регистрирует mailer `file` (config/mail.php): письма складываются как
     * `.eml` в `MAIL_FILE_PATH`. Для staging/prod остаётся `smtp`.
     */
    protected function configureMailTransport(): void
    {
        $this->app->afterResolving('mail.manager', static function ($manager): void {
            $manager->extend('file', static function (array $config = []): FileTransport {
                return new FileTransport((string) ($config['path'] ?? storage_path('app/mail')));
            });
        });
    }

    /**
     * Лимиты API v1 (TZ_DEVELOPER.md 7.1, AI-Фаза 7): публичные — 60/мин по IP,
     * с токеном — 300/мин по пользователю, загрузка — 10/мин.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', static fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));

        RateLimiter::for('api-authenticated', static fn (Request $request): Limit => Limit::perMinute(300)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        // Загрузка постов (ТЗ 9.2): 10/час пользователю, 60/час модератору/админу.
        RateLimiter::for('upload', static fn (Request $request): Limit => Limit::perHour(
            ($request->user()?->hasAnyRole(['moderator', 'admin']) ?? false) ? 60 : 10,
        )->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        // Поиск (ТЗ 9.2): 30/мин — и для API, и для веб-страницы постов.
        RateLimiter::for('search', static fn (Request $request): Limit => Limit::perMinute(30)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        // Комментарии (ТЗ 9.2): 20/час пользователю.
        RateLimiter::for('comment', static fn (Request $request): Limit => Limit::perHour(20)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        // Веб-интеракции, у которых лимитов не было (С5 пост-ревью 2026-11-23):
        // без них спам забивает очередь модерации. Ключ — пользователь, гость — по IP.
        // Пороги взяты по аналогии с ТЗ 9.2 (комментарии — 20/час).
        RateLimiter::for('dmail', static fn (Request $request): Limit => Limit::perHour(60)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        RateLimiter::for('note', static fn (Request $request): Limit => Limit::perHour(20)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        RateLimiter::for('forum-reply', static fn (Request $request): Limit => Limit::perHour(20)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        RateLimiter::for('tag-alias', static fn (Request $request): Limit => Limit::perHour(10)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        RateLimiter::for('tag-implication', static fn (Request $request): Limit => Limit::perHour(10)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        RateLimiter::for('flag', static fn (Request $request): Limit => Limit::perHour(20)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        // Подбор получателя DMail: поиск по пользователям на каждый ввод, поэтому
        // лимит минутный и щедрый, но не безграничный.
        RateLimiter::for('users-search', static fn (Request $request): Limit => Limit::perMinute(120)
            ->by('user:'.($request->user()?->getKey() ?? $request->ip())));

        // Медиа (Н2 пост-ревью): листинги тянут десятки файлов на страницу, поэтому
        // лимит щедрый — он против флуда, а не против просмотра. Ключ — пользователь
        // или IP; за nginx IP пока общий для всех гостей (С1, Волна 3).
        RateLimiter::for('media', static function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(1200)
                ->by($user !== null ? 'user:'.$user->getKey() : 'ip:'.$request->ip());
        });

        // Вход в API (С4 пост-ревью): порог как у веб-входа (5/мин на email+IP),
        // иначе перебор пароля не расходовал бы счётчик аккаунта.
        RateLimiter::for('api-login', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by(Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip())));
    }

    /**
     * Слушатели доменных событий (Фаза 4): сброс кэша связанных тегов.
     */
    protected function configureEvents(): void
    {
        Event::listen(PostTagsUpdated::class, InvalidateRelatedTagsCache::class);

        // Аналитика (ФАЗА 8.1): регистрация, комментарии, публикация постов.
        Event::listen([
            Registered::class,
            CommentPosted::class,
            PostStatusChanged::class,
        ], RecordAnalyticsEventListener::class);
    }

    /**
     * Полиморфные типы в БД — имена таблиц (аудит должен быть читаемым и стабильным).
     */
    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap(self::MORPH_MAP);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Н5 пост-ревью: строгая политика — не только в production, но и в staging
        // (тот же сервер, отдельная БД и домен). Правила — в PasswordPolicy.
        Password::defaults(fn (): ?Password => PasswordPolicy::for((string) app()->environment()));

        $this->configurePerformanceGuards();
    }

    /**
     * Границы производительности для разработки (Dev-ФАЗА 10).
     *
     * `preventLazyLoading()` ловит N+1 на страницах (по умолчанию — в local,
     * включается в любом окружении через `PREVENT_LAZY_LOADING=true`), а
     * `DB::listen()` пишет в лог запросы дольше `SLOW_QUERY_MS` (по умолчанию 200 мс).
     */
    protected function configurePerformanceGuards(): void
    {
        Model::preventLazyLoading((bool) config('performance.prevent_lazy_loading', false));
        Model::preventAccessingMissingAttributes(
            (bool) config('performance.prevent_accessing_missing_attributes', false),
        );

        $threshold = (int) config('performance.slow_query_ms', 200);

        if (! app()->environment(['local', 'testing']) || $threshold <= 0) {
            return;
        }

        DB::listen(static function ($query) use ($threshold): void {
            $time = (float) $query->time;

            if ($time >= $threshold) {
                Log::warning('Медленный запрос', [
                    'ms' => round($time, 1),
                    'sql' => $query->sql,
                ]);
            }
        });
    }
}
