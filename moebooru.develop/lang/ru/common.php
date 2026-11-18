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

    'footer' => '© :year Moebooru',

];
