<?php

namespace App\Services\Users;

use App\Contracts\MediaStorage;
use Illuminate\Http\UploadedFile;
use Imagick;
use ImagickPixel;
use RuntimeException;
use Throwable;

/**
 * Аватар пользователя (волна 17, `TODO.md` «Кроп и ресайз аватара»).
 *
 * Портреты с телефонов приходят с EXIF-ориентацией и любым соотношением
 * сторон: аватар должен быть квадратным и одного размера во всём UI, поэтому
 * файл авто-ориентируется, кропится по центру до меньшей стороны и
 * масштабируется до `media.avatar.size` (256×256) в WebP.
 *
 * Имя — MD5 содержимого (`avatars/{md5}.webp`), тот же принцип, что у постов:
 * повторная загрузка того же файла не создаёт копию. Метаданные
 * (`stripImage()`) не сохраняются: EXIF/GPS в публичном аватаре не нужны
 * (как у кадров/превью постов, Н9).
 *
 * Прямое поручение владельца 2026-12-05: Imagick-часть делает AI (граница
 * `TZ_AI.md` снята для этой задачи, см. `docs/plan-wave-17.md`).
 */
final class AvatarService
{
    private const MIN_SIZE = 32;

    private const MAX_SIZE = 1024;

    public function __construct(private readonly MediaStorage $storage) {}

    /**
     * Сохраняет аватар и возвращает путь на медиа-диске (`avatars/{md5}.webp`).
     *
     * @throws RuntimeException если файл не читается или не записался
     */
    public function store(UploadedFile $file): string
    {
        $path = (string) $file->getRealPath();
        $hash = md5_file($path);

        if ($hash === false) {
            throw new RuntimeException('Не удалось прочитать файл аватара');
        }

        $target = 'avatars/'.$hash.'.webp';

        try {
            $blob = $this->render($path);
        } catch (Throwable $exception) {
            throw new RuntimeException('Не удалось обработать аватар', 0, $exception);
        }

        if (! $this->storage->disk()->put($target, $blob)) {
            throw new RuntimeException('Не удалось сохранить аватар');
        }

        return $target;
    }

    /**
     * Квадрат `media.avatar.size` из любого изображения.
     */
    private function render(string $path): string
    {
        $size = $this->size();
        // `[0]` — только первый кадр: аватар не анимируется. Без селектора
        // `getImageBlob()` отдал бы всю последовательность кадров, у которых
        // после кропа/ресайза остались бы исходные размеры.
        $image = new Imagick($path.'[0]');

        try {
            // Портреты с телефона: поворот по EXIF — до кропа и strip.
            // `autoOrientImage()` есть не во всех сборках imagick (локально
            // 3.7 его нет), поэтому поворачиваем по `getImageOrientation()`.
            $this->orient($image);

            // CMYK (сканы/печать) в WebP не конвертируется корректно.
            if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
                $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            }

            $image->stripImage();

            $width = $image->getImageWidth();
            $height = $image->getImageHeight();
            $side = min($width, $height);

            if ($width !== $height) {
                $image->cropImage(
                    $side,
                    $side,
                    intdiv($width - $side, 2),
                    intdiv($height - $side, 2),
                );
                // После кропа у GIF/WebP остаётся virtual canvas — сбрасываем.
                $image->setImagePage(0, 0, 0, 0);
            }

            // Апскейл разрешён: аватар всегда одного размера во всём UI.
            if ($side !== $size) {
                $image->resizeImage($size, $size, Imagick::FILTER_LANCZOS, 1);
            }

            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($this->quality());

            return (string) $image->getImageBlob();
        } finally {
            $image->clear();
        }
    }

    private function size(): int
    {
        return max(self::MIN_SIZE, min(self::MAX_SIZE, (int) config('media.avatar.size', 256)));
    }

    /**
     * Поворот по EXIF-ориентации: 6/8 — 90/270, 3 — 180.
     *
     * Зеркальные варианты (2/4/5/7) у фото почти не встречаются: считаем их
     * «как есть», чтобы не усложнять. Ориентация сбрасывается в TOPLEFT —
     * иначе после `stripImage()` остался бы неверный маркер.
     */
    private function orient(Imagick $image): void
    {
        $rotation = match ($image->getImageOrientation()) {
            Imagick::ORIENTATION_RIGHTTOP => 90,
            Imagick::ORIENTATION_BOTTOMRIGHT => 180,
            Imagick::ORIENTATION_LEFTBOTTOM => 270,
            default => 0,
        };

        if ($rotation !== 0) {
            $image->rotateImage(new ImagickPixel('none'), $rotation);
        }

        $image->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
    }

    private function quality(): int
    {
        return max(10, min(100, (int) config('media.avatar.quality', 85)));
    }
}
