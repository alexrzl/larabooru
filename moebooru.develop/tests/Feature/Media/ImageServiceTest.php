<?php

use App\Services\ImageProcessing\ImageService;
use Illuminate\Http\UploadedFile;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * ImageService (TZ_DEVELOPER.md 3.1, 1.4.3; ADR-0019).
 */
beforeEach(function () {
    $this->manager = app(ImageManager::class);
    $this->service = app(ImageService::class);
    $this->tmp = sys_get_temp_dir().'/larabooru-media-test-'.uniqid();
    mkdir($this->tmp);
});

afterEach(function () {
    if (is_dir($this->tmp)) {
        foreach (glob($this->tmp.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tmp);
    }
});

test('process returns metadata for a static image', function () {
    $path = $this->tmp.'/test.png';
    $this->manager->createImage(64, 48)->fill('#ff0000')->encodeUsingFormat(Format::PNG)->save($path);

    $file = new UploadedFile($path, 'test.png', 'image/png', null, true);
    $data = $this->service->process($file);

    expect($data->md5)->toBe(md5_file($path))
        ->and($data->crc32)->toBe((int) hexdec((string) hash_file('crc32b', $path)))
        ->and($data->width)->toBe(64)
        ->and($data->height)->toBe(48)
        ->and($data->extension)->toBe('png')
        ->and($data->animated)->toBeFalse();
});

test('process detects animation and extracts frames as webp', function () {
    $path = $this->tmp.'/anim.gif';
    $gif = new Imagick;

    foreach ([1, 2, 3] as $index) {
        $frame = new Imagick;
        $frame->newImage(32, 32, new ImagickPixel('rgb(255, 0, 0)'));
        $frame->setImageDelay(10);
        $gif->addImage($frame);
    }

    $gif->setImageFormat('gif');
    $gif->writeImages($path, true);

    $file = new UploadedFile($path, 'anim.gif', 'image/gif', null, true);
    $data = $this->service->process($file);

    expect($data->animated)->toBeTrue();

    $frames = $this->service->extractFrames($path, $this->tmp, 10);

    expect($frames)->toHaveCount(3)
        ->and(file_exists($this->tmp.'/0.webp'))->toBeTrue()
        ->and(file_exists($this->tmp.'/2.webp'))->toBeTrue();
});

test('extract frames honours the configured maximum', function () {
    $path = $this->tmp.'/anim.gif';
    $gif = new Imagick;

    foreach ([1, 2, 3] as $index) {
        $frame = new Imagick;
        $frame->newImage(32, 32, new ImagickPixel('rgb(0, 200, 0)'));
        $frame->setImageDelay(10);
        $gif->addImage($frame);
    }

    $gif->setImageFormat('gif');
    $gif->writeImages($path, true);

    config(['media.frames.max' => 2]);

    $frames = $this->service->extractFrames($path, $this->tmp);

    // С17 пост-ревью: число кадров ограничено `media.frames.max`, а не хардкодом.
    expect($frames)->toHaveCount(2)
        ->and(file_exists($this->tmp.'/0.webp'))->toBeTrue()
        ->and(file_exists($this->tmp.'/2.webp'))->toBeFalse();
});

test('generateAnimatedSample writes a webp file', function () {
    $path = $this->tmp.'/anim.gif';
    $gif = new Imagick;
    $frame = new Imagick;
    $frame->newImage(2000, 100, new ImagickPixel('rgb(0, 0, 255)'));
    $gif->addImage($frame);
    $gif->setImageFormat('gif');
    $gif->writeImages($path, true);

    $target = $this->tmp.'/sample.webp';
    $this->service->generateAnimatedSample($path, $target);

    expect(file_exists($target))->toBeTrue();

    $size = getimagesize($target);
    expect($size)->not->toBeFalse()
        ->and($size[0])->toBeLessThanOrEqual(1500);
});
