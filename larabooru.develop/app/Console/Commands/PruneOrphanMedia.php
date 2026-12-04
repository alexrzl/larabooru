<?php

namespace App\Console\Commands;

use App\Contracts\MediaStorage;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Models\UserProfile;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Очистка осиротевших файлов медиа (волна 14, TODO «Очистка медиа-мусора»).
 *
 * Осиротевший — файл на диске `media`, на который не ссылается ни одна строка
 * `post_files.path`, `post_frames.file_path` или `user_profiles.avatar_path`
 * (ADR-0019: `post_files` — единственный источник истины по путям; таблица
 * `media` пакета служебная и здесь намеренно не читается).
 *
 * Правила безопасности:
 *  - сканируются только каталоги из `media.orphans.directories`; `tmp/` чистит
 *    отдельная команда `media:prune-temporary`, `quarantine/` не сканируется;
 *  - файлы моложе `media.orphans.min_age_hours` (24 ч) не трогаются: job
 *    обработки мог ещё не записать строку в `post_files`;
 *  - по умолчанию — только отчёт; перенос в карантин и удаление просроченного
 *    карантина выполняются с `--delete`;
 *  - карантин — `quarantine/{YYYY-MM-DD}/{исходный путь}`: дата в имени
 *    каталога, а не `mtime` (перенос может сохранить старое время файла),
 *    поэтому набор удаляется целиком, когда ему больше `quarantine_ttl_days`.
 */
final class PruneOrphanMedia extends Command
{
    protected $signature = 'media:prune-orphans
                            {--delete : Перенести сироты в карантин и удалить просроченный карантин}
                            {--hours= : Не трогать файлы моложе N часов (по умолчанию media.orphans.min_age_hours)}';

    protected $description = 'Найти медиа-файлы без строк в БД и убрать их в карантин';

    public function handle(MediaStorage $storage): int
    {
        $disk = $storage->disk();
        $delete = (bool) $this->option('delete');
        $hoursOption = $this->option('hours');
        $hours = $hoursOption === null
            ? null
            : filter_var($hoursOption, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        // Нечисловое значение (`--hours=abc`) не должно молча схлопываться в 0:
        // тогда порог отсечки — «сейчас», и сиротами окажется всё подряд.
        if ($hours === false) {
            $this->error('--hours должен быть неотрицательным целым числом.');

            return self::FAILURE;
        }

        $minAge = $hours ?? max(0, (int) config('media.orphans.min_age_hours', 24));

        $result = $this->findOrphans($disk, $minAge);
        $orphans = $result['orphans'];

        $this->line(sprintf(
            'Осиротевших файлов: %d (%s). Пропущено свежих (моложе %d ч): %d.',
            count($orphans),
            $this->bytes(array_sum($orphans)),
            $minAge,
            $result['young'],
        ));

        $this->printPreview(array_keys($orphans));

        if (! $delete) {
            $expired = $this->purgeQuarantine($disk, false);

            if ($orphans !== []) {
                $this->info('Режим отчёта: ничего не изменено. Перенос в карантин — с --delete.');
            }

            if ($expired > 0) {
                $this->line("Просроченных карантинных наборов: {$expired} (удалятся с --delete).");
            }

            return self::SUCCESS;
        }

        $moved = $this->quarantine($disk, array_keys($orphans));
        $purged = $this->purgeQuarantine($disk, true);

        $this->info("Перенесено в карантин: {$moved}; удалено просроченных наборов: {$purged}.");

        return self::SUCCESS;
    }

    /**
     * Файлы в каталогах медиа, которых нет ни у поста, ни у профиля.
     *
     * @return array{orphans: array<string, int>, young: int}
     */
    private function findOrphans(Filesystem $disk, int $minAge): array
    {
        $known = $this->knownPaths();
        $threshold = now()->subHours($minAge)->getTimestamp();

        $orphans = [];
        $young = 0;

        foreach ($this->directories() as $directory) {
            if (! $disk->directoryExists($directory)) {
                continue;
            }

            foreach ($disk->allFiles($directory) as $file) {
                // Скрытые служебные файлы (`.gitignore` — заглушка структуры
                // каталога в репозитории) не мусор и не сироты.
                if (str_starts_with(basename($file), '.')) {
                    continue;
                }

                if (isset($known[$file])) {
                    continue;
                }

                try {
                    $modified = $disk->lastModified($file);
                } catch (Throwable) {
                    continue; // файл исчез между листингом и проверкой
                }

                if ($modified >= $threshold) {
                    $young++;

                    continue;
                }

                $orphans[$file] = $this->size($disk, $file);
            }
        }

        return ['orphans' => $orphans, 'young' => $young];
    }

    /**
     * Пути, на которые ссылается БД (ADR-0019: таблица `media` не читается).
     *
     * Читаем курсором (`cursor()` — построчно, без буферизации всего результата):
     * на крупном борде `pluck()->all()` давал бы лишнюю полную копию путей в
     * памяти. Сам set известных путей неизбежен — по нему проверяется каждый файл.
     *
     * @return array<string, true>
     */
    private function knownPaths(): array
    {
        $known = [];

        $this->rememberPaths($known, PostFile::query()->select('path')->whereNotNull('path'), 'path');
        $this->rememberPaths($known, PostFrame::query()->select('file_path')->whereNotNull('file_path'), 'file_path');
        $this->rememberPaths($known, UserProfile::query()->select('avatar_path')->whereNotNull('avatar_path'), 'avatar_path');

        return $known;
    }

    /**
     * @param  array<string, true>  $known
     * @param  Builder<PostFile>|Builder<PostFrame>|Builder<UserProfile>  $query
     */
    private function rememberPaths(array &$known, Builder $query, string $column): void
    {
        foreach ($query->cursor() as $row) {
            $path = $row->getAttribute($column);

            if (is_string($path) && $path !== '') {
                $known[$path] = true;
            }
        }
    }

    /**
     * Каталоги для сканирования; защита от случайной настройки `tmp` и самого
     * карантина в списке (иначе чистка съела бы собственный карантин).
     *
     * @return list<string>
     */
    private function directories(): array
    {
        $skip = [
            trim((string) config('media.temporary.directory', 'tmp'), '/'),
            $this->quarantineDirectory(),
        ];

        $directories = [];

        foreach ((array) config('media.orphans.directories', []) as $directory) {
            $directory = trim((string) $directory, '/');

            if ($directory !== '' && ! in_array($directory, $skip, true)) {
                $directories[] = $directory;
            }
        }

        return $directories;
    }

    /**
     * Перенос сирот в карантин текущей даты.
     *
     * @param  list<string>  $files
     */
    private function quarantine(Filesystem $disk, array $files): int
    {
        $batch = $this->quarantineDirectory().'/'.now()->format('Y-m-d');
        $moved = 0;

        foreach ($files as $file) {
            try {
                if ($disk->move($file, $batch.'/'.$file)) {
                    $moved++;
                } else {
                    $this->warn("Не удалось перенести: {$file}");
                }
            } catch (Throwable $exception) {
                $this->warn("Не удалось перенести: {$file} ({$exception->getMessage()})");
            }
        }

        return $moved;
    }

    /**
     * Просроченные наборы карантина: считает всегда, удаляет только с `--delete`.
     */
    private function purgeQuarantine(Filesystem $disk, bool $delete): int
    {
        $root = $this->quarantineDirectory();

        if (! $disk->directoryExists($root)) {
            return 0;
        }

        $ttl = max(1, (int) config('media.orphans.quarantine_ttl_days', 7));
        $cutoff = now()->subDays($ttl)->startOfDay();
        $expired = 0;

        foreach ($disk->directories($root) as $batch) {
            $date = $this->batchDate(basename($batch));

            if ($date === null || $date->greaterThanOrEqualTo($cutoff)) {
                continue;
            }

            $expired++;

            if (! $delete) {
                continue;
            }

            try {
                $disk->deleteDirectory($batch);
            } catch (Throwable) {
                continue; // не удалось — набор удалится в следующий раз
            }
        }

        return $expired;
    }

    /**
     * Дата набора карантина из имени каталога; `null` — имя не наше, не трогаем.
     */
    private function batchDate(string $name): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $name);
        } catch (Throwable) {
            return null;
        }
    }

    private function quarantineDirectory(): string
    {
        return trim((string) config('media.orphans.quarantine_directory', 'quarantine'), '/');
    }

    /**
     * @param  list<string>  $files
     */
    private function printPreview(array $files): void
    {
        $limit = 20;

        foreach (array_slice($files, 0, $limit) as $file) {
            $this->line("  {$file}");
        }

        if (count($files) > $limit) {
            $this->line('  … ещё '.(count($files) - $limit));
        }
    }

    private function size(Filesystem $disk, string $file): int
    {
        try {
            return (int) $disk->size($file);
        } catch (Throwable) {
            return 0;
        }
    }

    private function bytes(int $bytes): string
    {
        return number_format($bytes, 0, ',', ' ').' Б';
    }
}
