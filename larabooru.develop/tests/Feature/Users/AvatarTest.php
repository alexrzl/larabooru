<?php

use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Imagick;
use ImagickDraw;
use ImagickPixel;

/**
 * Аватар: загрузка в профиле (кроп 256×256 WebP, волна 17), попадание в
 * shared-prop `auth.user.avatar`, замена старого файла и удаление.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/** Настоящий PNG нужного размера: сплошной зелёный. */
function avatarImage(int $width, int $height): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'larabooru-avatar-');

    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#00ff00'));
    $image->setImageFormat('png');
    $image->writeImage($path);
    $image->clear();

    return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
}

/** Зелёный центр и красные/синие полосы по краям — видно, что кроп центральный. */
function avatarStripedImage(): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'larabooru-avatar-');

    $image = new Imagick;
    $image->newImage(400, 200, new ImagickPixel('#00ff00'));

    $draw = new ImagickDraw;
    $draw->setFillColor(new ImagickPixel('#ff0000'));
    $draw->rectangle(0, 0, 99, 199);
    $draw->setFillColor(new ImagickPixel('#0000ff'));
    $draw->rectangle(300, 0, 399, 199);
    $image->drawImage($draw);

    $image->setImageFormat('png');
    $image->writeImage($path);
    $image->clear();

    return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
}

function avatarUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

/**
 * JPEG с настоящим EXIF-профилем: верх — красный, низ — зелёный.
 * Ориентация вставляется в APP1 вручную: `setImageOrientation()`/`setImageProperty`
 * при записи JPEG эту сборку Imagick не сохраняют проверяемым способом.
 */
function avatarJpegWithExif(int $orientation, int $width = 400, int $height = 200): UploadedFile
{
    $base = (string) tempnam(sys_get_temp_dir(), 'larabooru-avatar-').'.jpg';

    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#ff0000'));

    $draw = new ImagickDraw;
    $draw->setFillColor(new ImagickPixel('#00ff00'));
    $draw->rectangle(0, intdiv($height, 2), $width - 1, $height - 1);
    $image->drawImage($draw);

    $image->setImageFormat('jpeg');
    $image->setImageCompressionQuality(90);
    $image->writeImage($base);
    $image->clear();

    $jpeg = (string) file_get_contents($base);

    // APP1 Exif: "Exif\0\0", TIFF (little-endian), IFD0 с одним тегом Orientation.
    $payload = "Exif\0\0"
        .'II'.pack('v', 42).pack('V', 8)
        .pack('v', 1)
        .pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('V', $orientation)
        .pack('V', 0);

    $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

    $path = (string) tempnam(sys_get_temp_dir(), 'larabooru-avatar-').'.jpg';
    file_put_contents($path, substr($jpeg, 0, 2).$segment.substr($jpeg, 2));

    return new UploadedFile($path, 'avatar.jpg', 'image/jpeg', null, true);
}

/** Анимированный WebP из двух кадров. */
function avatarAnimatedWebp(): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'larabooru-avatar-').'.webp';

    $frames = [];

    foreach (['#ff0000', '#0000ff'] as $color) {
        $frame = new Imagick;
        $frame->newImage(100, 100, new ImagickPixel($color));
        $frame->setImageFormat('webp');
        $frames[] = $frame;
    }

    $animation = new Imagick;
    $animation->addImage($frames[0]->getImage());
    $animation->addImage($frames[1]->getImage());
    $animation->writeImages($path, true);

    foreach ([...$frames, $animation] as $image) {
        $image->clear();
    }

    return new UploadedFile($path, 'avatar.webp', 'image/webp', null, true);
}

/** Валидный заголовок PNG, но файл обрезан: `image` пройдёт, Imagick — нет. */
function avatarBrokenPng(): UploadedFile
{
    $source = tempnam(sys_get_temp_dir(), 'larabooru-avatar-');
    $image = new Imagick;
    $image->newImage(100, 100, new ImagickPixel('#00ff00'));
    $image->setImageFormat('png');
    $image->writeImage($source);
    $image->clear();

    $path = (string) tempnam(sys_get_temp_dir(), 'larabooru-avatar-');
    file_put_contents($path, substr((string) file_get_contents($source), 0, 40));

    return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
}

test('avatar from profile is shared to the frontend', function () {
    $user = avatarUser();
    UserProfile::query()->create([
        'user_id' => $user->getKey(),
        'avatar_path' => 'avatars/test-hash.png',
    ]);

    $props = $this->actingAs($user)->get('/favorites')->viewData('page')['props'];

    expect($props['auth']['user']['avatar'])->toContain('/media/avatars/test-hash.png');
});

test('user without avatar gets null and the header falls back to the icon', function () {
    $user = avatarUser();
    UserProfile::query()->create(['user_id' => $user->getKey(), 'avatar_path' => null]);

    $props = $this->actingAs($user)->get('/favorites')->viewData('page')['props'];

    expect($props['auth']['user']['avatar'])->toBeNull();
});

test('uploaded avatar is center-cropped and converted to 256 webp', function () {
    Storage::fake('media');

    $user = avatarUser();
    $profile = UserProfile::query()->create([
        'user_id' => $user->getKey(),
        'avatar_path' => 'avatars/old.png',
    ]);

    Storage::disk('media')->put('avatars/old.png', 'x');

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarStripedImage(), 'bio' => ''])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $profile->refresh();
    $disk = Storage::disk('media');

    expect($profile->avatar_path)
        ->toStartWith('avatars/')
        ->toEndWith('.webp')
        ->and($disk->exists($profile->avatar_path))->toBeTrue()
        ->and($disk->exists('avatars/old.png'))->toBeFalse();

    $image = new Imagick($disk->path($profile->avatar_path));

    expect($image->getImageWidth())->toBe(256)
        ->and($image->getImageHeight())->toBe(256)
        ->and($image->getImageFormat())->toBe('WEBP');

    // Центральный кроп: боковые красная/синяя полосы не попали в аватар.
    $pixel = $image->getImagePixelColor(128, 128)->getColor();

    expect($pixel['g'])->toBeGreaterThan(200)
        ->and($pixel['r'])->toBeLessThan(100)
        ->and($pixel['b'])->toBeLessThan(100);

    $image->clear();
});

test('square source is resized to the configured avatar size', function () {
    Storage::fake('media');

    $user = avatarUser();

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarImage(1024, 1024), 'bio' => ''])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $profile = $user->profile()->firstOrFail();
    $image = new Imagick(Storage::disk('media')->path((string) $profile->avatar_path));

    expect($image->getImageWidth())->toBe(256)
        ->and($image->getImageHeight())->toBe(256);

    $image->clear();
});

test('cropped avatar is served through the media endpoint', function () {
    Storage::fake('media');

    $user = avatarUser();

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarImage(300, 300), 'bio' => ''])
        ->assertRedirect();

    $profile = $user->profile()->firstOrFail();

    $this->actingAs($user)
        ->get('/media/'.$profile->avatar_path)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/webp');
});

test('a non-image file is rejected', function () {
    $user = avatarUser();

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => UploadedFile::fake()->create('notes.txt', 10)])
        ->assertSessionHasErrors('avatar');
});

test('remove_avatar clears the path and deletes the file', function () {
    Storage::fake('media');

    $user = avatarUser();
    $profile = UserProfile::query()->create([
        'user_id' => $user->getKey(),
        'avatar_path' => 'avatars/old.webp',
    ]);

    Storage::disk('media')->put('avatars/old.webp', 'x');

    $this->actingAs($user)
        ->patch('/profile', ['remove_avatar' => true, 'bio' => ''])
        ->assertRedirect();

    expect($profile->fresh()->avatar_path)->toBeNull()
        ->and(Storage::disk('media')->exists('avatars/old.webp'))->toBeFalse();
});

test('exif orientation is applied before the crop', function () {
    Storage::fake('media');

    $user = avatarUser();

    // Исходник 400×200: верх красный, низ зелёный; EXIF-ориентация 6 (90° CW).
    // После поворота низ уходит влево — левый край кропа зелёный. Без
    // поворота тот же пиксель взят из верхней (красной) половины.
    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarJpegWithExif(6), 'bio' => ''])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $profile = $user->profile()->firstOrFail();
    $image = new Imagick(Storage::disk('media')->path((string) $profile->avatar_path));

    $pixel = $image->getImagePixelColor(20, 40)->getColor();

    expect($pixel['g'])->toBeGreaterThan(200)
        ->and($pixel['r'])->toBeLessThan(100)
        ->and($image->getImageWidth())->toBe(256)
        ->and($image->getImageHeight())->toBe(256);

    $image->clear();
});

test('exif metadata is stripped from the avatar', function () {
    Storage::fake('media');

    $user = avatarUser();

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarJpegWithExif(1), 'bio' => ''])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $profile = $user->profile()->firstOrFail();
    $image = new Imagick(Storage::disk('media')->path((string) $profile->avatar_path));

    expect($image->getImageProfiles('*', false))->toBe([]);

    $image->clear();
});

test('an animated source produces a single-frame avatar', function () {
    Storage::fake('media');

    $user = avatarUser();

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarAnimatedWebp(), 'bio' => ''])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $profile = $user->profile()->firstOrFail();
    $image = new Imagick(Storage::disk('media')->path((string) $profile->avatar_path));

    expect($image->getNumberImages())->toBe(1)
        ->and($image->getImageWidth())->toBe(256)
        ->and($image->getImageHeight())->toBe(256);

    $image->clear();
});

test('a broken image returns a field error instead of a 500', function () {
    Storage::fake('media');

    $user = avatarUser();

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarBrokenPng(), 'bio' => ''])
        ->assertRedirect()
        ->assertSessionHasErrors(['avatar' => __('common.avatar_failed')]);
});

test('a too large source image is rejected by the dimension limit', function () {
    $user = avatarUser();
    $max = (int) config('media.avatar.max_dimension', 8192);

    $this->actingAs($user)
        ->patch('/profile', ['avatar' => avatarImage($max + 1, 10), 'bio' => ''])
        ->assertSessionHasErrors('avatar');
});

test('a shared avatar file is kept while another profile uses it', function () {
    Storage::fake('media');

    Storage::disk('media')->put('avatars/shared.png', 'x');

    $first = avatarUser();
    $firstProfile = UserProfile::query()->create([
        'user_id' => $first->getKey(),
        'avatar_path' => 'avatars/shared.png',
    ]);

    $second = avatarUser();
    UserProfile::query()->create([
        'user_id' => $second->getKey(),
        'avatar_path' => 'avatars/shared.png',
    ]);

    $this->actingAs($first)
        ->patch('/profile', ['avatar' => avatarImage(300, 300), 'bio' => ''])
        ->assertRedirect();

    // Файл у второго пользователя не пропал: имя — MD5 содержимого.
    expect(Storage::disk('media')->exists('avatars/shared.png'))->toBeTrue()
        ->and($firstProfile->fresh()?->avatar_path)->not->toBe('avatars/shared.png');
});
