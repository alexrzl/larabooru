<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Common Language Lines
    |--------------------------------------------------------------------------
    |
    | Общие тексты интерфейса (TZ_AI 1.3): кнопки, навигация, статусы.
    | Доступны в Svelte через $t('common.welcome') — см. resources/js/stores/locale.ts.
    | Полный набор переводов по модулям — AI-Фаза 9.
    |
    */

    'welcome' => 'Добро пожаловать',

    'home' => 'Главная',
    'dashboard' => 'Панель управления',
    'save' => 'Сохранить',
    'cancel' => 'Отмена',
    'create' => 'Создать',
    'edit' => 'Редактировать',
    'delete' => 'Удалить',
    'search' => 'Поиск',
    'users' => 'Пользователи',
    'hidden_posts' => 'Скрытые посты',
    'actions' => 'Действия',
    'back' => 'Назад',
    'close' => 'Закрыть',
    'confirm' => 'Подтвердить',
    'empty' => 'Пока ничего нет',
    'show_more' => 'Показать ещё',
    'loading' => 'Загрузка…',

    'yes' => 'Да',
    'no' => 'Нет',
    'error' => 'Ошибка',
    'request_failed' => 'Не удалось выполнить запрос. Попробуйте ещё раз.',
    'forbidden' => 'Недостаточно прав',
    'success' => 'Готово',
    'account_banned' => 'Ваш аккаунт заблокирован.',
    'ip_banned_notice' => 'Доступ с вашего IP-адреса заблокирован.',
    'email_not_verified' => 'Подтвердите e-mail, чтобы войти.',
    'tags' => 'Теги',
    'visibility' => 'Видимость',
    'upload_queued' => 'Файл принят: пост обрабатывается.',
    'upload_duplicate' => 'Такой файл уже загружен (дубликат по MD5).',

    // Real-time (TZ_DEVELOPER.md 6): тост о новом личном сообщении.
    'dmail_received' => 'Новое сообщение от :name',

    // Пагинация (ui/Pagination, ADR-0009 — курсорная).
    'pagination_prev' => 'Назад',
    'pagination_next' => 'Вперёд',
    'pagination_label' => 'Постраничная навигация',

    // Теги (TagInput/TagPill, ADR-0010).

    // Цветовые схемы (ADR-0022).
    'color_scheme_title' => 'Цветовая схема',
    'color_scheme_description' => 'Палитра интерфейса: у каждой схемы есть дневной и ночной вариант',
    'color_scheme_default' => 'По умолчанию',
    'color_scheme_aria' => 'Выбор цветовой схемы',

    // Режим день/ночь (AppearanceTabs).
    'appearance_label' => 'Режим: день, ночь или как в системе',
    'appearance_light' => 'День',
    'appearance_dark' => 'Ночь',
    'appearance_system' => 'Как в системе',

    // Переключатель темы в меню пользователя (доступен любому залогиненному).
    'theme' => 'Тема',
    'theme_all_schemes' => 'Все схемы',

    // Страницы постов (AI-Фаза 7.3, 7.6, 7.9).
    'posts' => 'Посты',
    'posts_empty' => 'Постов не найдено',
    'posts_empty_hint' => 'Измените фильтры или загрузите первый пост',
    'favorites' => 'Избранное',
    'any' => 'Любой',
    'sort' => 'Сортировка',
    'apply' => 'Применить',
    'reset' => 'Очистить',
    'reset_all' => 'Сбросить всё',
    'comments' => 'Комментарии',
    'comments_empty' => 'Комментариев пока нет',
    'comment_placeholder' => 'Ваш комментарий',
    'comment_add' => 'Отправить',
    'comment_added' => 'Комментарий добавлен',
    'notifications' => 'Уведомления',
    'edited' => 'изменено',
    'notifications_empty' => 'Пока ничего нет',
    'notifications_read_all' => 'Прочитать все',
    'notifications_all' => 'Все уведомления',
    'notifications_filter_all' => 'Все',
    'notifications_filter_unread' => 'Непрочитанные',
    'notifications_mark_read' => 'Отметить прочитанным',
    'notification_comment_reply' => 'ответил на ваш комментарий',
    'notification_forum_reply' => 'ответил в теме форума',
    'comment_reply' => 'Ответить',
    'comment_reply_to' => 'ответ на комментарий',
    'comment_reply_cancel' => 'Отменить ответ',
    'comment_parent_invalid' => 'Нельзя ответить на комментарий другого поста',
    'forum_reply_dmail_subject' => 'Вам ответили в теме форума',
    'forum_reply_dmail_body' => 'На ваше сообщение ответили: «:excerpt»'."\n".'Открыть тему: :url',
    'comment_reply_dmail_subject' => 'Вам ответили на комментарий',
    'comment_reply_dmail_body' => 'На ваш комментарий ответили: «:excerpt»'."\n".'Открыть пост: :url',
    'vote_own_post' => 'Нельзя голосовать за свой пост.',
    'vote_already' => 'Вы уже голосовали за этот пост. Сначала отзовите голос.',
    'vote_unavailable' => 'Голосовать можно только за опубликованный пост.',
    'flag_sent' => 'Жалоба отправлена модераторам',
    'flag_already' => 'Вы уже жаловались на этот пост — жалоба на рассмотрении.',
    'flag_already_resolved' => 'Жалоба уже закрыта.',
    'note_invalid_geometry' => 'Некорректная геометрия заметки (координаты 0..1, прямоугольник в пределах изображения).',
    'note_saved' => 'Заметка сохранена',
    'status' => 'Статус',
    'created_at' => 'Создан',
    'saved' => 'Изменения сохранены',
    'deleted' => 'Удалено',
    'unsaved_changes' => 'Есть несохранённые изменения',
    'unsaved_changes_hint' => 'Если закрыть окно сейчас, введённые данные будут потеряны.',
    'discard_changes' => 'Закрыть без сохранения',
    'keep_editing' => 'Продолжить редактирование',

    // Теги и художники (AI-Фаза 7.4, 7.5).
    'tag_category' => [
        'general' => 'Общие',
        'artist' => 'Художники',
        'copyright' => 'Копирайт',
        'character' => 'Персонажи',
        'meta' => 'Мета',
    ],
    'tag_manage' => 'Управление тегами',
    'tag_name_required' => 'Имя тега не может быть пустым.',
    'tag_protected' => 'Тег защищён от автоматических изменений',
    'tag_name_taken' => 'Тег с таким именем уже существует.',
    'tag_alias_cycle' => 'Цикл алиасов: тег не может ссылаться сам на себя по цепочке.',
    'alias_already_approved' => 'Алиас уже одобрен.',
    'alias_target_missing' => 'Целевой тег не найден или удалён.',
    'implication_already_approved' => 'Импликация уже одобрена.',
    'alias_created' => 'Алиас предложен',
    'implication_created' => 'Импликация предложена',
    'approve' => 'Утвердить',
    'pending' => 'Ожидает',
    'reason' => 'Причина',
    'posts_count' => 'Постов',
    'is_ambiguous' => 'Неоднозначный',
    'artists' => 'Художники',
    'artists_empty' => 'Художников не найдено',
    'artist_search_placeholder' => 'Имя художника…',
    'artist_urls' => 'Ссылки',
    'artist_alias_of' => 'Алиас',
    'artist_group' => 'Группа',
    'artist_edit' => 'Правка художника',
    'url_add' => 'Добавить ссылку',

    // Форум, пулы, модерация (AI-Фаза 7.6–7.9).
    'title' => 'Заголовок',
    'name' => 'Название',
    'description' => 'Описание',
    'is_public' => 'Публичный',
    'forum' => 'Форум',
    'lock' => 'Закрыть тему',
    'pools' => 'Пулы',
    'post_id_hint' => 'ID или ULID поста',
    'post_not_found' => 'Пост не найден',
    'comments_moderation' => 'Модерация комментариев',
    'notes_moderation' => 'Модерация заметок',
    'spam' => 'Спам',
    'not_spam' => 'Не спам',
    'moderate' => 'Модерировать',
    'active' => 'Активна',
    'duplicate_url' => 'Такая ссылка уже добавлена.',

    'url_not_allowed' => 'Ссылку по этому адресу использовать нельзя.',

    'more' => 'Подробнее',

    'author' => 'Автор',
    'anonymous' => 'Аноним',

    // Админка (AI-Фаза 7.11).
    'admin' => 'Админка',
    'admin_users' => 'Пользователи',
    'admin_bans' => 'Баны',
    'admin_ip_bans' => 'IP-баны',
    'user_banned' => 'Пользователь забанен',
    'artist_merge_self' => 'Нельзя слить художника с самим собой.',
    'ban_self' => 'Нельзя забанить самого себя.',
    'user_unbanned' => 'Бан снят',
    'ip_banned' => 'IP-адрес забанен',
    'ip_unbanned' => 'Бан IP снят',
    'role' => 'Роль',
    'flagged_posts' => 'Жалобы',
    'analytics' => 'Аналитика',
    'jobs' => 'Задачи очереди',
    'settings' => 'Настройки',
    'site_settings' => 'Настройки сайта',
    'logout' => 'Выйти',
    'account' => 'Аккаунт',
    'moderation' => 'Модерация',

    // Профиль и DMail (AI-Фаза 7.2, 7.10).
    'profile' => 'Профиль',
    'handle' => 'Handle',
    'handle_hint' => 'Латиница, цифры, _ . - ; 3–32 символа. Используется для поиска и упоминаний',
    'roles' => 'Роли',
    'registered_at' => 'Регистрация',
    'subscriptions_hint' => 'Сохранённые поисковые запросы по тегам',
    'dmails' => 'Личные сообщения',
    'subject' => 'Тема',
    'message' => 'Сообщение',
    'send_message' => 'Отправить',
    'sending' => 'Отправка…',
    'comment_sent_hint' => 'Комментарий отправлен — появится через мгновение',
    'message_sent_hint' => 'Сообщение отправлено',
    'recipient' => 'Получатель',
    'recipient_id_hint' => 'ID пользователя',
    'recipient_search_placeholder' => 'Начните вводить имя…',
    'unread' => 'Непрочитанных',
    'reply' => 'Ответить',
    'dmail_sent' => 'Сообщение отправлено',
    'dmail_self' => 'Нельзя отправить сообщение самому себе',
    'dmail_recipient_off' => 'Получатель отключил приём личных сообщений',
    'avatar_failed' => 'Не удалось обработать аватар — попробуйте другой файл.',

    // Каркас интерфейса (V17) и бейдж непрочитанного (V14).
    'navigation' => 'Навигация',
    'skip_to_content' => 'Перейти к содержимому',
    'toggle_sidebar' => 'Переключить боковую панель',
    'breadcrumb' => 'Навигационная цепочка',
    'preview' => 'Предпросмотр',
    'account_unread' => 'Аккаунт, непрочитанных сообщений: :count',
    'notifications_unread' => 'Уведомления, непрочитанных: :count',

    'footer' => '© :year Larabooru',
    'repository' => 'Репозиторий',
    'documentation' => 'Документация',

];
