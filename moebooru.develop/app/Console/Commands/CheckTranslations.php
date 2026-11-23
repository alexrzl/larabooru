<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;

/**
 * Проверка переводов (AI-Фаза 9): каждый ключ, который использует фронтенд
 * (`$t('common.x')`, `translate('auth.y')`), должен существовать в `lang/ru`
 * и `lang/en`.
 *
 * Запуск: `php artisan app:check-translations`. Код возврата 1 — есть пропуски
 * (можно ставить в CI отдельным шагом, не в основном прогоне тестов).
 */
final class CheckTranslations extends Command
{
    protected $signature = 'app:check-translations';

    protected $description = 'Проверить, что все $t(...) ключи есть в lang/ru и lang/en';

    public function handle(): int
    {
        $keys = $this->usedKeys();
        $translations = [
            'ru' => $this->flatten('ru'),
            'en' => $this->flatten('en'),
        ];

        $failed = false;

        foreach ($translations as $locale => $messages) {
            $missing = array_values(array_filter($keys, static fn (string $key): bool => ! array_key_exists($key, $messages)));

            if ($missing === []) {
                $this->info("{$locale}: все ключи на месте (".count($keys).')');

                continue;
            }

            $failed = true;
            $this->warn("{$locale}: нет ".count($missing).' ключей');

            foreach ($missing as $key) {
                $this->line('  - '.$key);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function usedKeys(): array
    {
        $base = base_path('resources/js');
        $keys = [];

        if (! is_dir($base)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $extension = strtolower($file->getExtension());

            if (! in_array($extension, ['svelte', 'ts'], true)) {
                continue;
            }

            $content = (string) file_get_contents($file->getPathname());

            preg_match_all('/(?:\$t|translate)\(\s*[\'"]([a-z0-9_]+\.[a-z0-9_.]+)[\'"]/', $content, $matches);

            foreach ($matches[1] as $key) {
                $keys[$key] = true;
            }
        }

        $list = array_keys($keys);
        sort($list);

        return array_map('strval', $list);
    }

    /**
     * @return array<string, string>
     */
    private function flatten(string $locale): array
    {
        $path = lang_path($locale);
        $result = [];

        foreach (glob($path.'/*.php') ?: [] as $file) {
            $group = basename($file, '.php');
            /** @var array<string, mixed> $messages */
            $messages = require $file;

            foreach (Arr::dot($messages) as $key => $value) {
                $result[$group.'.'.$key] = is_scalar($value)
                    ? (string) $value
                    : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
            }
        }

        return $result;
    }
}
