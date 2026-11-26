<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Уведомление администраторов о падении job (TZ_DEVELOPER.md 3.2, 6.5).
 */
final class JobFailedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $jobName,
        public readonly string $error,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Larabooru: задача завершилась с ошибкой')
            ->line('Задача: '.$this->jobName)
            ->line('Ошибка: '.$this->error);
    }
}
