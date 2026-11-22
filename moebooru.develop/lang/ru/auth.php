<?php

/**
 * Тексты страниц аутентификации и настроек (AI-Фаза 7.1).
 *
 * Ключи вида `auth.login_title` приходят на фронт через `HandleInertiaRequests`
 * (`translations`), страницы используют `$t('auth.*')`.
 */
return [
    // Официальные ключи Laravel: файл полностью заменяет `lang/{locale}/auth.php`,
    // поэтому стандартные сообщения обязаны здесь остаться.
    'failed' => 'Неверный e-mail или пароль.',
    'password' => 'Неверный пароль.',
    'throttle' => 'Слишком много попыток. Попробуйте через :seconds секунд.',

    // Заголовки страниц (экспортируются из `layout`-модуля страницы).
    'login_title' => 'Вход в аккаунт',
    'login_description' => 'Введите e-mail и пароль, чтобы войти',
    'register_title' => 'Создание аккаунта',
    'register_description' => 'Заполните поля ниже, чтобы зарегистрироваться',
    'forgot_title' => 'Восстановление пароля',
    'forgot_description' => 'Укажите e-mail — пришлём ссылку для сброса пароля',
    'reset_title' => 'Новый пароль',
    'reset_description' => 'Введите новый пароль для аккаунта',
    'verify_title' => 'Подтверждение e-mail',
    'verify_description' => 'Подтвердите адрес по ссылке из письма',
    'confirm_title' => 'Подтверждение пароля',
    'confirm_description' => 'Закрытая область: подтвердите пароль, чтобы продолжить',

    // Поля и подписи.
    'email' => 'E-mail',
    'email_placeholder' => 'email@example.com',
    'password' => 'Пароль',
    'password_confirm' => 'Повторите пароль',
    'name' => 'Имя',
    'name_placeholder' => 'Имя и фамилия',
    'remember' => 'Запомнить меня',

    // Действия.
    'login_button' => 'Войти',
    'register_button' => 'Создать аккаунт',
    'forgot_button' => 'Отправить ссылку',
    'forgot_link' => 'Забыли пароль?',
    'reset_button' => 'Сохранить пароль',
    'resend_button' => 'Отправить письмо ещё раз',
    'confirm_button' => 'Подтвердить',
    'log_in' => 'Войти',
    'sign_up' => 'Зарегистрироваться',
    'log_out' => 'Выйти',
    'no_account' => 'Нет аккаунта?',
    'have_account' => 'Уже есть аккаунт?',
    'or_return' => 'Или вернуться ко',
    'verify_sent' => 'Новая ссылка отправлена на адрес, указанный при регистрации',

    // Настройки (заголовки раздела).
    'settings_title' => 'Настройки',
    'settings_description' => 'Профиль и параметры аккаунта',
    'settings_profile_breadcrumb' => 'Настройки профиля',
    'settings_profile_title' => 'Профиль',
    'settings_profile_description' => 'Измените имя и адрес e-mail',
    'settings_email_unverified' => 'Адрес e-mail не подтверждён.',
    'settings_resend' => 'Отправить письмо ещё раз',
    'settings_verify_sent' => 'Новая ссылка отправлена на ваш адрес',
    'settings_security_breadcrumb' => 'Безопасность',
    'settings_password_title' => 'Смена пароля',
    'settings_password_description' => 'Длинный случайный пароль повышает безопасность аккаунта',
    'current_password' => 'Текущий пароль',
    'new_password' => 'Новый пароль',
    'settings_appearance_breadcrumb' => 'Внешний вид',
    'appearance_description' => 'Настройте внешний вид интерфейса',
    'delete_account_title' => 'Удаление аккаунта',
    'delete_account_description' => 'Удалить аккаунт и все его данные',
    'warning' => 'Внимание',
    'delete_account_warning' => 'Действуйте осторожно: это нельзя отменить.',
    'delete_account_confirm' => 'Вы уверены, что хотите удалить аккаунт?',
    'delete_account_confirm_description' => 'После удаления все данные аккаунта будут удалены безвозвратно. Введите пароль, чтобы подтвердить.',
    'delete_account_button' => 'Удалить аккаунт',
    'security' => 'Безопасность',
    'appearance' => 'Внешний вид',

    // Двухфакторная проверка.
    'two_factor_title' => 'Двухфакторная проверка',
    'two_factor_description' => 'Введите код из приложения-аутентификатора',
    'two_factor_auth_title' => 'Код приложения',
    'two_factor_auth_description' => 'Введите код из приложения-аутентификатора',
    'two_factor_recovery_title' => 'Резервный код',
    'two_factor_recovery_description' => 'Введите один из резервных кодов, чтобы получить доступ',
    'two_factor_use_auth' => 'войти по коду приложения',
    'two_factor_use_recovery' => 'войти по резервному коду',
    'two_factor_code' => 'Код',
    'recovery_code' => 'Резервный код',
    'recovery_code_placeholder' => 'Введите резервный код',
    'or_you_can' => 'или вы можете',
    'continue' => 'Продолжить',
];
