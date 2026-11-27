<?php

namespace App\Services\ImageProcessing;

use App\DTO\ImageData;
use Illuminate\Http\UploadedFile;
use Imagick;
use ImagickPixel;
use Intervention\Image\ImageManager;

/**
 * Обработка изображений и анимаций (TZ_DEVELOPER.md 3.1, 1.4.3; ADR-0019).
 *
 * Превью 400×400 и сэмпл 1500×1500 для статичных изображений делает Media Library
 * (конверсии), здесь — только метаданные, кадры анимаций и производные для
 * анимированных источников: статичное превью (первый кадр) и анимированный sample.
 */
final class ImageService
{
    public function __construct(private readonly ImageManager $manager) {}

    /**
     * Метаданные изображения: MD5, CRC32, MIME, размеры, признак анимации.
     */
    public function process(UploadedFile $file): ImageData
    {
        $path = (string) $file->getRealPath();
        $image = $this->manager->decodePath($path);

        // Признак анимации считаем по Imagick: `Intervention::count()` на GIF
        // отдаёт 1 даже для многокадрового файла, из-за чего анимированные посты
        // шли по «статичной» ветке (превью 6 МБ, статичный sample).
        $animation = new Imagick($path);
        $animated = $animation->getNumberImages() > 1;
        $animation->clear();

        return new ImageData(
            md5: (string) md5_file($path),
            crc32: (int) hexdec((string) hash_file('crc32b', $path)),
            mime: (string) $file->getMimeType(),
            extension: strtolower($file->getClientOriginalExtension()),
            size: (int) $file->getSize(),
            width: $image->width(),
            height: $image->height(),
            animated: $animated,
        );
    }

    /**
     * Кадры анимации (GIF/WebP) в WebP (TZ_DEVELOPER.md 1.4.3: `post_frames`).
     *
     * С17 пост-ревью 2026-11-23: раньше на каждый кадр вызывался `decodePath()`,
     * то есть файл декодировался заново до 60 раз — 60× CPU/память в очереди
     * `images`. Теперь файл читается один раз (`Imagick`), кадры берутся из уже
     * декодированной последовательности, число кадров ограничено конфигом.
     *
     * @return list<string> абсолютные пути сохранённых кадров (0.webp, 1.webp, …)
     */
    public function extractFrames(string $path, string $directory, ?int $maxFrames = null): array
    {
        $maxFrames ??= (int) config('media.frames.max', 60);

        $animation = new Imagick($path);
        $total = $animation->getNumberImages();

        if ($total <= 1) {
            $animation->clear();

            return [];
        }

        $count = max(0, min($total, $maxFrames));
        $frames = [];

        for ($index = 0; $index < $count; $index++) {
            $animation->setIteratorIndex($index);
            $frame = $animation->getImage();
            $framePath = $directory.'/'.$index.'.webp';

            $frame->setImageFormat('webp');
            $frame->setImageCompressionQuality(80);
            // Н9: кадр — производное, EXIF/GPS ему не нужны.
            $frame->stripImage();
            $frame->writeImage($framePath);
            $frame->clear();

            $frames[] = $framePath;
        }

        $animation->clear();

        return $frames;
    }

    /**
     * Сжатый анимированный sample для GIF/WebP (TZ_DEVELOPER.md 1.4.3).
     *
     * Конверсии Media Library дают статичный кадр, поэтому анимированный sample
     * генерируется здесь (уточнение к ADR-0019). Кадры ограничены `$maxFrames`
     * и размером `$maxDimension`: без лимитов 64-кадровый GIF превращается
     * в 6-мегабайтный WebP.
     */
    public function generateAnimatedSample(
        string $sourcePath,
        string $targetPath,
        int $maxDimension = 1000,
        int $quality = 65,
        int $maxFrames = 48,
    ): void {
        $animation = new Imagick($sourcePath);

        if ($animation->getNumberImages() <= 1) {
            $animation->clear();
            $this->generateStaticPreview($sourcePath, $targetPath, $maxDimension, $quality);

            return;
        }

        $frameCount = min($animation->getNumberImages(), max(1, $maxFrames));
        $output = new Imagick;

        for ($index = 0; $index < $frameCount; $index++) {
            $animation->setIteratorIndex($index);
            $frame = $animation->getImage();
            $this->scaleDown($frame, $maxDimension);
            // Н9: кадр — производное, EXIF/GPS ему не нужны.
            $frame->stripImage();
            $output->addImage($frame);
            $frame->clear();
        }

        $animation->clear();

        $output->setImageFormat('webp');
        $output->setImageCompressionQuality($quality);
        $output->writeImages($targetPath, true);
        $output->clear();
    }

    /**
     * Статичное превью из первого кадра (для GIF/WebP).
     *
     * Превью в сетке не должно анимироваться: браузер грузит его на каждую
     * карточку, а анимированный WebP весит мегабайты. Первый кадр — 400×400
     * WebP, как и у статичных изображений.
     */
    public function generateStaticPreview(
        string $sourcePath,
        string $targetPath,
        int $maxDimension = 400,
        int $quality = 90,
    ): void {
        $animation = new Imagick($sourcePath);
        $animation->setIteratorIndex(0);

        $frame = $animation->getImage();
        $this->scaleDown($frame, $maxDimension);
        $frame->setImageFormat('webp');
        $frame->setImageCompressionQuality($quality);
        $frame->stripImage();
        $frame->writeImage($targetPath);
        $frame->clear();
        $animation->clear();
    }

    /**
     * JPG полного размера из PNG-оригинала (белая подложка вместо прозрачности).
     *
     * Нужен для пункта «Скачать увеличенную версию»: PNG остаётся оригиналом,
     * а JPG тех же размеров весит меньше и не теряет прозрачность в чёрное.
     */
    public function generateOriginalJpg(string $sourcePath, string $targetPath, int $quality = 90): bool
    {
        $image = new Imagick($sourcePath);

        if ($image->getImageAlphaChannel()) {
            $image->setImageBackgroundColor(new ImagickPixel('white'));
            $image = $image->flattenImages();
        }

        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality($quality);
        $image->stripImage();
        $image->writeImage($targetPath);
        $image->clear();

        return true;
    }

    /**
     * Уменьшает кадр до `$maxDimension` по большей стороне, но НЕ увеличивает:
     * `thumbnailImage()` апскейлит маленькие кадры, и 64 кадра 269×266
     * раздувались до 1200² — очередь падала по OOM на 2 ГБ RAM.
     */
    private function scaleDown(Imagick $frame, int $maxDimension): void
    {
        $width = $frame->getImageWidth();
        $height = $frame->getImageHeight();
        $largest = max($width, $height);

        if ($largest <= $maxDimension) {
            return;
        }

        $ratio = $maxDimension / $largest;
        $frame->scaleImage(
            max(1, (int) round($width * $ratio)),
            max(1, (int) round($height * $ratio)),
        );
    }
}
