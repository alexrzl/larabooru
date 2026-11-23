<?php

namespace App\Mail\Transport;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Файловая «ловушка» писем для локальной разработки (аналог заглушки OpenServer).
 *
 * Письма не отправляются, а складываются как `.eml` в каталог
 * (`MAIL_FILE_PATH`, по умолчанию `storage/app/mail/ГГГГ-ММ-ДД`). Файл можно
 * открыть любым почтовым клиентом: видны тема, адреса, HTML-часть и вложения.
 *
 * Подключается как mailer `file` (`config/mail.php`), регистрация — в
 * `AppServiceProvider::configureMailTransport()`.
 */
final class FileTransport implements TransportInterface
{
    public function __construct(private readonly string $directory) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
    {
        $sent = new SentMessage($message, $envelope ?? Envelope::create($message));

        $directory = rtrim($this->directory, '/\\').DIRECTORY_SEPARATOR.date('Y-m-d');

        if (! is_dir($directory) && ! mkdir($directory, 0o775, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Не удалось создать каталог для писем: '.$directory);
        }

        $file = $directory.DIRECTORY_SEPARATOR.date('His').'-'.substr(sha1(uniqid('', true)), 0, 8).'.eml';

        file_put_contents($file, $sent->toString());

        return $sent;
    }

    public function __toString(): string
    {
        return 'file://'.$this->directory;
    }
}
