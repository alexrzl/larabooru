<?php

/**
 * Тексты раздела «Посты» (TZ_AI.md Фаза 9): загрузка, карточка, голосование, жалобы, теги поста.
 *
 * Ключи вида `posts.upload_title`; общие кнопки и статусы остаются в `common`.
 */
return [

    'upload' => 'Загрузить',
    'upload_drop_hint' => 'Перетащите файл сюда или нажмите, чтобы выбрать',
    'upload_limits' => 'Изображения: до :image · видео: до :video',
    'upload_too_large' => 'Файл больше допустимого размера (:size).',
    'upload_progress' => 'Загрузка: :percent%',
    'upload_submit' => 'Загрузить',
    'source' => 'Источник',
    'rating' => 'Рейтинг',
    // Подписи значений (V12.5): рейтинг и видимость — booru-термины.
    'rating_values' => [
        'safe' => 'Безопасный',
        'questionable' => 'Сомнительный',
        'explicit' => 'Откровенный',
    ],
    'visibility' => [
        'public' => 'Публичный',
        'unlisted' => 'По ссылке',
        'private' => 'Приватный',
    ],
    'tags_placeholder' => 'Добавить тег…',
    'favorites_empty' => 'В избранном пока пусто',
    'upload_title' => 'Загрузить пост',
    'upload_modal_hint' => 'Файл обработается в очереди: превью, сэмпл, кадры',
    'edit_modal_hint' => 'Правка метаданных поста',
    'tab_basic' => 'Основное',
    'tags_edit_hint' => 'Алиасы и импликации применятся автоматически',
    'delete_confirm' => 'Пост будет удалён вместе с файлами. Действие необратимо.',
    'fresh' => 'Свежее',
    'post_card_label' => 'Пост #:id — рейтинг: :rating',
    'id' => 'Id',
    'size' => 'Размер',
    'likes' => 'Лайки',
    'options' => 'Опции',
    'previous' => 'Предыдущий',
    'next' => 'Следующий',
    'download_full' => 'Скачать увеличенную версию',
    'download_png' => 'Скачать PNG',
    'all_tags' => 'все (:count)',
    'processing_title' => 'Запись в обработке',
    'processing_hint' => 'медиа ещё готовится, страница обновится автоматически. Если выбран «Публичный», до окончания обработки пост скрыт из ленты.',
    'best_week' => 'Лучшее за неделю',
    'best_month' => 'Лучшее за месяц',
    'sort_newest' => 'Новые',
    'sort_score' => 'По оценке',
    'sort_favorites' => 'По избранному',
    'related_tags' => 'Связанные теги',
    'related_posts' => 'Похожие посты',
    'vote_up' => 'Плюс',
    'vote_down' => 'Минус',
    'vote_remove' => 'Отозвать голос',
    'favorite' => 'В избранное',
    'unfavorite' => 'Из избранного',
    'flag' => 'Пожаловаться',
    'flag_reason' => 'Причина жалобы',
    'flag_send' => 'Отправить жалобу',
    'notes' => 'Заметки',
    'add_notes' => 'Добавить заметки',
    'manage_notes' => 'Управлять заметками',
    'tag_history' => 'История тегов',
    'file_size' => 'Размер',
    'favorites_count' => 'В избранном',
    'job_progress_toast' => 'Обработка (:type): :progress%',
    'search_too_many_terms' => 'Слишком много условий поиска: максимум :max.',

];
