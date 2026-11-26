<?php

use App\Rules\ImageFileRule;
use Illuminate\Http\UploadedFile;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Валидация изображения по заголовку (С16 пост-ревью 2026-11-23).
 *
 * Глубокое декодирование ушло в job, поэтому правило проверяет только magic bytes,
 * расширение, MIME и размеры из заголовка — дешёво и без «бомбы» в FPM.
 */
beforeEach(function () {
    $this->tmp = sys_get_temp_dir().'/larabooru-rule-test-'.uniqid();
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

/**
 * @return list<string>
 */
function imageRuleFailures(string $path, string $name, string $mime): array
{
    $failures = [];

    (new ImageFileRule)->validate(
        'file',
        new UploadedFile($path, $name, $mime, null, true),
        function (string $message) use (&$failures): void {
            $failures[] = $message;
        },
    );

    return $failures;
}

test('an image larger than the configured dimension is rejected', function () {
    config(['media.limits.image_max_dimension' => 100]);

    $path = $this->tmp.'/wide.png';
    app(ImageManager::class)
        ->createImage(200, 8)
        ->fill('#ffffff')
        ->encodeUsingFormat(Format::PNG)
        ->save($path);

    $failures = imageRuleFailures($path, 'wide.png', 'image/png');

    expect($failures)->toHaveCount(1)
        ->and($failures[0])->toContain('Слишком большое изображение');
});

test('a file with an image header but a broken body is rejected without decoding', function () {
    // Валидная JPEG-сигнатура (finfo видит image/jpeg), но нет SOF — getimagesize
    // не может прочитать размеры. Полного декодирования при этом не происходит.
    $path = $this->tmp.'/broken.jpg';
    file_put_contents($path, "\xFF\xD8\xFF\xE0".str_repeat("\0", 64));

    $failures = imageRuleFailures($path, 'broken.jpg', 'image/jpeg');

    expect($failures)->toHaveCount(1)
        ->and($failures[0])->toContain('повреждён');
});

test('a valid image passes the rule', function () {
    $path = $this->tmp.'/ok.png';
    app(ImageManager::class)
        ->createImage(64, 48)
        ->fill('#123456')
        ->encodeUsingFormat(Format::PNG)
        ->save($path);

    expect(imageRuleFailures($path, 'ok.png', 'image/png'))->toBe([]);
});
