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

    'app_name' => 'Moebooru',
    'welcome' => 'Добро пожаловать',

    'dashboard' => 'Панель управления',
    'save' => 'Сохранить',
    'cancel' => 'Отмена',
    'create' => 'Создать',
    'edit' => 'Редактировать',
    'delete' => 'Удалить',
    'search' => 'Поиск',
    'actions' => 'Действия',
    'back' => 'Назад',
    'close' => 'Закрыть',
    'confirm' => 'Подтвердить',
    'loading' => 'Загрузка…',
    'empty' => 'Пока ничего нет',

    'yes' => 'Да',
    'no' => 'Нет',
    'error' => 'Ошибка',
    'success' => 'Готово',
    'account_banned' => 'Ваш аккаунт заблокирован.',
    'upload_drop_hint' => 'Перетащите файл сюда или нажмите, чтобы выбрать',
    'upload_limits' => 'Изображения: до :image · видео: до :video',
    'upload_submit' => 'Загрузить',
    'tags' => 'Теги',
    'source' => 'Источник',
    'rating' => 'Рейтинг',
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
    'tags_placeholder' => 'Добавить тег…',
    'tags_remove' => 'Удалить тег :name',
    'tags_suggestions' => 'Подсказки тегов',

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

    // Страницы постов (AI-Фаза 7.3, 7.6, 7.9).
    'posts' => 'Посты',
    'posts_empty' => 'Постов не найдено',
    'posts_empty_hint' => 'Измените фильтры или загрузите первый пост',
    'favorites' => 'Избранное',
    'favorites_empty' => 'В избранном пока пусто',
    'upload_title' => 'Загрузить пост',
    'any' => 'Любой',
    'sort' => 'Сортировка',
    'sort_newest' => 'Новые',
    'sort_score' => 'По оценке',
    'sort_favorites' => 'По избранному',
    'apply' => 'Применить',
    'related_tags' => 'Связанные теги',
    'related_posts' => 'Похожие посты',
    'comments' => 'Комментарии',
    'comments_empty' => 'Комментариев пока нет',
    'comment_placeholder' => 'Ваш комментарий',
    'comment_add' => 'Отправить',
    'comment_added' => 'Комментарий добавлен',
    'vote_up' => 'Плюс',
    'vote_down' => 'Минус',
    'favorite' => 'В избранное',
    'unfavorite' => 'Из избранного',
    'flag' => 'Пожаловаться',
    'flag_reason' => 'Причина жалобы',
    'flag_send' => 'Отправить жалобу',
    'flag_sent' => 'Жалоба отправлена модераторам',
    'notes' => 'Заметки',
    'note_add' => 'Добавить заметку',
    'note_type' => 'Тип заметки',
    'note_body' => 'Текст',
    'note_saved' => 'Заметка сохранена',
    'tag_history' => 'История тегов',
    'status' => 'Статус',
    'created_at' => 'Создан',
    'file_size' => 'Размер',
    'favorites_count' => 'В избранном',
    'saved' => 'Изменения сохранены',
    'deleted' => 'Удалено',

    'footer' => '© :year Moebooru',

];
