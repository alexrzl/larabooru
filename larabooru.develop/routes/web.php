<?php

use App\Http\Controllers\AdminAnalyticsController;
use App\Http\Controllers\AdminFlaggedController;
use App\Http\Controllers\AdminJobController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\Api\V1\OpenApiController;
use App\Http\Controllers\ArtistController;
use App\Http\Controllers\BanController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DmailController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\ForumPostController;
use App\Http\Controllers\ForumTopicController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IpBanController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PoolController;
use App\Http\Controllers\PoolPostController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TagAliasController;
use App\Http\Controllers\TagBulkController;
use App\Http\Controllers\TagCategoryColorController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TagHistoryController;
use App\Http\Controllers\TagImplicationController;
use App\Http\Controllers\UserSearchController;
use App\Http\Middleware\SearchStatementTimeout;
use Illuminate\Support\Facades\Route;

// Health-check для мониторинга и деплоя (docs/dev-phase-01.md 1.4.3).
// Вне auth: отдаёт только статус проверок, без чувствительных данных.
Route::get('health', HealthController::class)->name('health');

// Тестовая Inertia-страница на `/` (AI-Фаза 1, п. 1.1).
// Позже `/` станет списком постов (AI-Фаза 7.3, `pages/posts/Index.svelte`).
Route::get('/', [HomeController::class, 'index'])
    ->middleware(SearchStatementTimeout::class)
    ->name('home');

// Раздача медиа (TZ_DEVELOPER.md 3.3, ADR-0019, ADR-0020):
// public/unlisted — доступны всем, private — только автору и стаффу.
Route::get('media/{path}', MediaController::class)
    ->where('path', '.*')
    ->middleware('throttle:media')
    ->name('media.show');

// Публичные страницы постов (ADR-0013: гость только читает; видимость поста
// проверяет `PostPolicy::view()` через `#[Authorize]`).
// `posts/create` объявлен до `posts/{post}`, иначе «create» попал бы в ULID.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('posts/create', [PostController::class, 'create'])->name('posts.create');
});

// С11/B24: лимит `statement_timeout` — только для поиска (непустой `tags`),
// ставится и снимается middleware вокруг запроса.
Route::get('posts', [PostController::class, 'index'])
    ->middleware(['throttle:search', SearchStatementTimeout::class])
    ->name('posts.index');

// Один адрес поста: числовой id (как в блоке «Id») или ULID для старых ссылок.
// Две отдельные регистрации `posts/{post}` конфликтуют: Laravel сравнивает
// маршруты без учёта поля привязки, и одна перекрывает другую.
Route::get('posts/{post}', [PostController::class, 'show'])
    ->where('post', '[0-9]+|[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
    ->name('posts.show');

// B1: следующая страница комментариев для «Показать ещё» (JSON, курсор).
// Публичная, как и страница поста; видимость проверяется политикой (404).
Route::get('posts/{post:ulid}/comments', [CommentController::class, 'page'])
    ->whereUlid('post')
    ->name('comments.page');

Route::middleware(['auth', 'verified'])->group(function (): void {
    // Сводка для стаффа: Dashboard остаётся, но не как заглушка и не для всех
    // (решение владельца 2026-11-28, доступ проверяет DashboardController).
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Уведомления в интерфейсе: страница со списком (волна 7) + отметка
    // «прочитано»; краткий список для шапки — shared-prop `notifications`.
    Route::get('notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])
        ->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])
        ->name('notifications.read');

    // Загрузка поста (TZ_DEVELOPER.md 3.4)
    Route::post('posts', [PostController::class, 'store'])->middleware('throttle:upload')->name('posts.store');

    // Правка и удаление (тела — заготовки Actions, Фаза 6)
    Route::get('posts/{post:ulid}/edit', [PostController::class, 'edit'])
        ->whereUlid('post')
        ->name('posts.edit');

    Route::match(['put', 'patch'], 'posts/{post:ulid}', [PostController::class, 'update'])
        ->whereUlid('post')
        ->name('posts.update');

    // Передача детей другому родителю без удаления (волна 24).
    Route::post('posts/{post:ulid}/transfer-children', [PostController::class, 'transferChildren'])
        ->whereUlid('post')
        ->name('posts.transfer-children');

    Route::delete('posts/{post:ulid}', [PostController::class, 'destroy'])
        ->whereUlid('post')
        ->name('posts.destroy');

    // Действия пользователя на странице поста (Фаза 7.3/7.6/7.9)
    Route::post('posts/{post:ulid}/vote', [PostController::class, 'vote'])
        ->whereUlid('post')
        ->name('posts.vote');
    Route::delete('posts/{post:ulid}/vote', [PostController::class, 'unvote'])
        ->whereUlid('post')
        ->name('posts.unvote');

    Route::post('posts/{post:ulid}/flag', [PostController::class, 'flag'])
        ->middleware('throttle:flag')
        ->whereUlid('post')
        ->name('posts.flag');

    Route::post('posts/{post:ulid}/comments', [CommentController::class, 'store'])->middleware('throttle:comment')
        ->whereUlid('post')
        ->name('comments.store');

    Route::post('posts/{post:ulid}/notes', [NoteController::class, 'store'])
        ->middleware('throttle:note')
        ->whereUlid('post')
        ->name('notes.store');

    // Избранное (TZ_AI.md Фаза 7.3)
    Route::get('favorites', [FavoriteController::class, 'index'])->name('favorites.index');

    Route::post('posts/{post:ulid}/favorite', [FavoriteController::class, 'store'])
        ->whereUlid('post')
        ->name('favorites.store');

    Route::delete('posts/{post:ulid}/favorite', [FavoriteController::class, 'destroy'])
        ->whereUlid('post')
        ->name('favorites.destroy');
});

// Теги: статические разделы управления — до `tags/{tag:slug}` (иначе «aliases»
// попал бы в slug тега).
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('tags/aliases', [TagAliasController::class, 'index'])->name('tags.aliases');
    Route::post('tag-aliases', [TagAliasController::class, 'store'])->middleware('throttle:tag-alias')->name('tag-aliases.store');
    Route::patch('tag-aliases/{alias}/approve', [TagAliasController::class, 'approve'])->name('tag-aliases.approve');
    Route::delete('tag-aliases/{alias}', [TagAliasController::class, 'destroy'])->name('tag-aliases.destroy');

    Route::get('tags/implications', [TagImplicationController::class, 'index'])->name('tags.implications');
    Route::post('tag-implications', [TagImplicationController::class, 'store'])->middleware('throttle:tag-implication')->name('tag-implications.store');
    Route::patch('tag-implications/{implication}/approve', [TagImplicationController::class, 'approve'])->name('tag-implications.approve');
    Route::delete('tag-implications/{implication}', [TagImplicationController::class, 'destroy'])->name('tag-implications.destroy');
});

Route::get('tags', [TagController::class, 'index'])->name('tags.index');

// Цвета групп тегов — только администратор (проверка роли в контроллере).
Route::patch('tags/colors', [TagCategoryColorController::class, 'update'])
    ->middleware(['auth', 'verified'])
    ->name('tags.colors.update');

Route::get('tags/{tag:slug}', [TagController::class, 'show'])->name('tags.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('tags/{tag:slug}/edit', [TagController::class, 'edit'])->name('tags.edit');

    // Массовые операции над тегами (волна 15): до `tags/{tag:slug}`, иначе PATCH
    // с slug «bulk» попал бы в маршрут правки тега.
    Route::patch('tags/bulk', TagBulkController::class)->name('tags.bulk');

    Route::match(['put', 'patch'], 'tags/{tag:slug}', [TagController::class, 'update'])->name('tags.update');

    // История тега, откат, отключение и мягкое удаление — модератор/админ
    // (проверка в `TagHistoryController` через `TagPolicy::manageHistory`).
    Route::get('tags/{tag:slug}/history', [TagHistoryController::class, 'index'])->name('tags.history');
    Route::post('tags/{tag:slug}/history/{history}/revert', [TagHistoryController::class, 'revert'])
        ->name('tags.history.revert');
    Route::patch('tags/{tag:slug}/disable', [TagHistoryController::class, 'disable'])->name('tags.disable');
    Route::patch('tags/{tag:slug}/enable', [TagHistoryController::class, 'enable'])->name('tags.enable');
    Route::delete('tags/{tag:slug}', [TagHistoryController::class, 'destroy'])->name('tags.destroy');
    Route::post('tags/{tag:slug}/restore', [TagHistoryController::class, 'restore'])
        ->withTrashed()
        ->name('tags.restore');
});

// Художники (реестр + ссылки; посты — по одноимённому тегу категории artist).
Route::get('artists', [ArtistController::class, 'index'])->name('artists.index');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('artists/create', [ArtistController::class, 'create'])->name('artists.create');
    Route::post('artists', [ArtistController::class, 'store'])->name('artists.store');
});

Route::get('artists/{artist:ulid}', [ArtistController::class, 'show'])->name('artists.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('artists/{artist:ulid}/edit', [ArtistController::class, 'edit'])->name('artists.edit');
    Route::match(['put', 'patch'], 'artists/{artist:ulid}', [ArtistController::class, 'update'])->name('artists.update');
    Route::delete('artists/{artist:ulid}', [ArtistController::class, 'destroy'])->name('artists.destroy');
});

// Форум (TZ_AI.md 7.7): `forum/create` — до `forum/{topic:ulid}`.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('forum/create', [ForumTopicController::class, 'create'])->name('forum.create');
    Route::post('forum', [ForumTopicController::class, 'store'])->name('forum.store');
});

Route::get('forum', [ForumTopicController::class, 'index'])->name('forum.index');

Route::get('forum/{topic:ulid}', [ForumTopicController::class, 'show'])->name('forum.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('forum/{topic:ulid}/edit', [ForumTopicController::class, 'edit'])->name('forum.edit');
    Route::match(['put', 'patch'], 'forum/{topic:ulid}', [ForumTopicController::class, 'update'])->name('forum.update');
    Route::delete('forum/{topic:ulid}', [ForumTopicController::class, 'destroy'])->name('forum.destroy');
    Route::post('forum/{topic:ulid}/replies', [ForumPostController::class, 'store'])->middleware('throttle:forum-reply')->name('forum.replies.store');
    Route::delete('forum/{topic:ulid}/replies/{post:ulid}', [ForumPostController::class, 'destroy'])
        ->name('forum.replies.destroy');
});

// Пулы (TZ_AI.md 7.8): `pools/create` — до `pools/{pool:ulid}`.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('pools/create', [PoolController::class, 'create'])->name('pools.create');
    Route::post('pools', [PoolController::class, 'store'])->name('pools.store');
});

Route::get('pools', [PoolController::class, 'index'])->name('pools.index');

Route::get('pools/{pool:ulid}', [PoolController::class, 'show'])->name('pools.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('pools/{pool:ulid}/edit', [PoolController::class, 'edit'])->name('pools.edit');
    Route::match(['put', 'patch'], 'pools/{pool:ulid}', [PoolController::class, 'update'])->name('pools.update');
    Route::delete('pools/{pool:ulid}', [PoolController::class, 'destroy'])->name('pools.destroy');
    Route::post('pools/{pool:ulid}/posts', [PoolPostController::class, 'store'])->name('pools.posts.store');
    Route::delete('pools/{pool:ulid}/posts/{post:ulid}', [PoolPostController::class, 'destroy'])->name('pools.posts.destroy');
    Route::patch('pools/{pool:ulid}/posts/order', [PoolPostController::class, 'reorder'])->name('pools.posts.reorder');
});

// Модерация комментариев и заметок (TZ_AI.md 7.6, 7.9).
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('comments', [CommentController::class, 'index'])->name('comments.index');
    Route::patch('comments/{comment:ulid}', [CommentController::class, 'update'])->name('comments.update');
    Route::patch('comments/{comment:ulid}/moderate', [CommentController::class, 'moderate'])->name('comments.moderate');
    Route::delete('comments/{comment:ulid}', [CommentController::class, 'destroy'])->name('comments.destroy');

    Route::get('notes', [NoteController::class, 'index'])->name('notes.index');
    Route::get('notes/{note:ulid}/versions', [NoteController::class, 'versions'])->name('notes.versions');
    Route::match(['put', 'patch'], 'notes/{note:ulid}', [NoteController::class, 'update'])->name('notes.update');
    Route::delete('notes/{note:ulid}', [NoteController::class, 'destroy'])->name('notes.destroy');
});

// Профиль (TZ_AI.md 7.2): личный кабинет, чёрный список тегов, подписки.
// Имена `account.*`, потому что `profile.edit/update/destroy` уже заняты
// настройками starter kit (`routes/settings.php`, `/settings/profile`).
Route::middleware(['auth', 'verified'])->group(function (): void {
    // Выбор получателя DMail (7.10). Статический путь — раньше будущего
    // `users/{user}` из админки (батч D3).
    Route::get('users/search', UserSearchController::class)->middleware('throttle:users-search')->name('users.search');

    Route::get('profile', [ProfileController::class, 'show'])->name('account.show');
    Route::get('profile/edit', [ProfileController::class, 'edit'])->name('account.edit');
    Route::patch('profile', [ProfileController::class, 'update'])->name('account.update');
    Route::get('profile/blacklist', [ProfileController::class, 'blacklist'])->name('account.blacklist');
    Route::put('profile/blacklist', [ProfileController::class, 'updateBlacklist'])->name('account.blacklist.update');
    Route::get('profile/subscriptions', [ProfileController::class, 'subscriptions'])->name('account.subscriptions');
    Route::post('profile/subscriptions', [ProfileController::class, 'storeSubscription'])->name('account.subscriptions.store');
    Route::delete('profile/subscriptions/{subscription}', [ProfileController::class, 'destroySubscription'])
        ->name('account.subscriptions.destroy');

    // Личные сообщения (TZ_AI.md 7.10): `dmails/create` — до `dmails/{thread:ulid}`.
    Route::get('dmails/create', [DmailController::class, 'create'])->name('dmails.create');
    Route::post('dmails', [DmailController::class, 'store'])->middleware('throttle:dmail')->name('dmails.store');
    Route::get('dmails', [DmailController::class, 'index'])->name('dmails.index');
    Route::get('dmails/{thread:ulid}', [DmailController::class, 'show'])->name('dmails.show');
    Route::patch('dmails/{dmail:ulid}', [DmailController::class, 'update'])->middleware('throttle:dmail')->name('dmails.update');
});

// Админка (TZ_AI.md 7.11): пользователи, баны, IP-баны. Доступ — права
// `users.view` / `users.ban` (проверяются в контроллерах и `UserPolicy`).
Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('users/{user}', [AdminUserController::class, 'show'])->name('users.show');
    Route::patch('users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role');

    Route::get('bans', [BanController::class, 'index'])->name('bans.index');
    Route::get('bans/create', [BanController::class, 'create'])->name('bans.create');
    Route::post('bans', [BanController::class, 'store'])->name('bans.store');
    Route::delete('bans/{ban}', [BanController::class, 'destroy'])->name('bans.destroy');

    Route::get('ip-bans', [IpBanController::class, 'index'])->name('ip-bans.index');
    Route::get('ip-bans/create', [IpBanController::class, 'create'])->name('ip-bans.create');
    Route::post('ip-bans', [IpBanController::class, 'store'])->name('ip-bans.store');
    Route::delete('ip-bans/{ipBan}', [IpBanController::class, 'destroy'])->name('ip-bans.destroy');

    // Модерация, задачи, аналитика, настройки (7.11, батч D4).
    Route::get('flagged', [AdminFlaggedController::class, 'index'])->name('flagged.index');
    Route::patch('flagged/{flag}/resolve', [AdminFlaggedController::class, 'resolve'])->name('flagged.resolve');

    Route::get('jobs', [AdminJobController::class, 'index'])->name('jobs.index');
    Route::get('jobs/{task:ulid}', [AdminJobController::class, 'show'])->name('jobs.show');

    Route::get('analytics', [AdminAnalyticsController::class, 'index'])->name('analytics.index');

    Route::get('settings', [AdminSettingsController::class, 'index'])->name('settings.index');
    Route::patch('settings', [AdminSettingsController::class, 'update'])->name('settings.update');
    Route::patch('settings/platform', [AdminSettingsController::class, 'updatePlatform'])->name('settings.platform');
    // V12.4: одна форма на странице настроек — сохраняем оба блока разом.
    Route::patch('settings/all', [AdminSettingsController::class, 'updateAll'])->name('settings.update_all');
});

// Документация API: в prod — только админ (Scribe заменён генератором из маршрутов).
Route::get('docs', [OpenApiController::class, 'docs'])
    ->middleware(app()->isProduction() ? ['auth', 'role:admin'] : [])
    ->name('docs');

require __DIR__.'/settings.php';

// Страница приёмки Svelte-компонентов (AI-Фаза 6, приёмка фазы).
// Вне local маршрута нет (в prod его не существует); в тестах он есть,
// чтобы проверять рендер страницы в CI.
if (app()->isLocal() || app()->runningUnitTests()) {
    Route::inertia('dev/ui-kit', 'Dev/UiKit')->name('dev.ui-kit');
}
