<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Приёмка Фазы 3: форматы изображений (TZ_DEVELOPER.md 1.4.3, 3.4).
 */
function uploadedImage(string $extension, Format $format): UploadedFile
{
    $path = sys_get_temp_dir().'/larabooru-format-'.uniqid().'.'.$extension;
    app(ImageManager::class)->createImage(240, 160)->fill('#22aa66')->encodeUsingFormat($format)->save($path);

    $mime = match ($extension) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'heic', 'heif' => 'image/heic',
        default => 'application/octet-stream',
    };

    return new UploadedFile($path, 'upload.'.$extension, $mime, null, true);
}

test('jpeg, png and webp uploads are accepted and processed', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    // AVIF/HEIC в автотесте не используются: локальный php_imagick падает
    // при кодировании AVIF (heap corruption). Поддержка форматов проверяется
    // чек-листом 1.4.6 (Imagick целью) и в Docker-образе.
    $cases = [
        ['jpg', Format::JPEG],
        ['png', Format::PNG],
        ['webp', Format::WEBP],
    ];

    $processed = 0;

    foreach ($cases as [$extension, $format]) {
        try {
            $file = uploadedImage($extension, $format);
        } catch (Throwable) {
            continue; // драйвер не умеет писать этот формат в текущем окружении
        }

        $this->actingAs($user)
            ->post(route('posts.store'), ['file' => $file])
            ->assertRedirectContains('/posts/');

        $processed++;
    }

    expect($processed)->toBe(count($cases))
        ->and(Post::query()->count())->toBe($processed)
        ->and(Post::query()->where('status', Post::STATUS_ACTIVE)->count())->toBe($processed);
});
