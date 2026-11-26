<?php

use App\Support\Media\MediaType;
use Illuminate\Http\UploadedFile;

/**
 * Определение типа файла по содержимому (Д5/С23 пост-ревью 2026-11-23).
 *
 * Используются настоящие `UploadedFile`, а не `Illuminate\Http\Testing\File`:
 * последний подменяет `getMimeType()` типом по имени и не даёт проверить,
 * что источник истины — содержимое файла.
 */
function mediaTypeFixture(string $content, string $name, string $clientMime): UploadedFile
{
    $path = sys_get_temp_dir().'/larabooru-mediatype-'.uniqid().'.'.pathinfo($name, PATHINFO_EXTENSION);
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, $clientMime, null, true);
}

function mediaTypePngContent(): string
{
    ob_start();

    $image = imagecreatetruecolor(10, 10);
    imagefill($image, 0, 0, imagecolorallocate($image, 34, 170, 102));
    imagepng($image);

    return (string) ob_get_clean();
}

test('the extension is taken from the detected mime type, not from the name', function () {
    // Содержимое — PNG, имя и клиентский MIME — JPEG.
    $file = mediaTypeFixture(mediaTypePngContent(), 'art.jpg', 'image/jpeg');

    expect(MediaType::extensionFor($file))->toBe('png');
});

test('a matching name and content keeps its extension', function () {
    $file = mediaTypeFixture(mediaTypePngContent(), 'art.png', 'image/png');

    expect(MediaType::extensionFor($file))->toBe('png');
});

test('an unmapped mime type falls back to the file name extension', function () {
    // Текстовый файл не отображён в `media.mime_extensions`; валидация до этого
    // места такой файл не допустит, но расширение должно остаться определённым.
    $file = mediaTypeFixture('hello', 'notes.txt', 'text/plain');

    expect(MediaType::extensionFor($file))->toBe('txt');
});
