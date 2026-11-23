<?php

namespace App\Support\Http;

use Illuminate\Validation\ValidationException;

/**
 * Защита от SSRF (TZ_DEVELOPER.md 9.4).
 *
 * Используется там, где сервер сам ходит по внешнему URL (сейчас такой фичи нет —
 * сервис подготовлен для будущего импорта «загрузка по URL»). Правила:
 *  - только схемы `http`/`https`;
 *  - хост не должен резолвиться в приватный/служебный адрес
 *    (`10/8`, `172.16–31`, `192.168/16`, `127/8`, `169.254/16`, `::1`, `fc00::/7`);
 *  - размер ответа и таймаут ограничиваются конфигом;
 *  - `Content-Type` должен входить в разрешённый список.
 */
final class UrlGuard
{
    public function isAllowed(string $url): bool
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['host'], $parts['scheme'])) {
            return false;
        }

        if (! in_array(mb_strtolower($parts['scheme']), $this->allowedSchemes(), true)) {
            return false;
        }

        return $this->resolvesToPublicIp(mb_strtolower($parts['host']));
    }

    public function assertAllowed(string $url): void
    {
        if (! $this->isAllowed($url)) {
            throw ValidationException::withMessages([
                'url' => __('common.url_not_allowed'),
            ]);
        }
    }

    public function isAllowedContentType(?string $contentType): bool
    {
        if ($contentType === null || $contentType === '') {
            return false;
        }

        $type = mb_strtolower(trim(explode(';', $contentType)[0]));

        /** @var list<string> $allowed */
        $allowed = (array) config('security.ssrf.allowed_content_types', []);

        foreach ($allowed as $pattern) {
            if ($pattern === $type) {
                return true;
            }

            if (str_ends_with($pattern, '/*') && str_starts_with($type, substr($pattern, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    public function maxBytes(): int
    {
        return (int) config('security.ssrf.max_bytes', 10_485_760);
    }

    public function timeout(): int
    {
        return (int) config('security.ssrf.timeout', 10);
    }

    /**
     * @return list<string>
     */
    private function allowedSchemes(): array
    {
        /** @var list<string> $schemes */
        $schemes = (array) config('security.ssrf.allowed_schemes', ['http', 'https']);

        return $schemes;
    }

    /**
     * Хост считается безопасным, если **все** его адреса публичные: иначе
     * `evil.com → 127.0.0.1` обошёл бы защиту.
     */
    private function resolvesToPublicIp(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicIp($host);
        }

        $addresses = [];

        $ipv4 = gethostbynamel($host);

        if (is_array($ipv4)) {
            $addresses = $ipv4;
        }

        $records = @dns_get_record($host, DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        if ($addresses === []) {
            return false; // имя не резолвится — не ходим
        }

        foreach ($addresses as $address) {
            if (! $this->isPublicIp($address)) {
                return false;
            }
        }

        return true;
    }

    private function isPublicIp(string $ip): bool
    {
        // FILTER_FLAG_NO_PRIV_RANGE | NO_RES_RANGE отсекают приватные и
        // служебные диапазоны (включая loopback и link-local).
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}
