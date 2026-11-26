<?php

use App\Models\Post;
use App\Services\Media\MediaPathGenerator;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Пути медиа (ADR-0019, TZ_DEVELOPER.md 3.3) и конверсии на коллекциях Post.
 */
test('path generator builds originals/frames/conversions paths', function () {
    $post = Post::factory()->create(['md5' => str_repeat('b', 32)]);
    $generator = new MediaPathGenerator;

    $original = new Media;
    $original->setRawAttributes([
        'collection_name' => 'original',
        'file_name' => 'x.png',
        'created_at' => now(),
    ], true);
    $original->setRelation('model', $post);

    $frames = new Media;
    $frames->setRawAttributes([
        'collection_name' => 'frames',
        'file_name' => '0.webp',
        'created_at' => now(),
    ], true);
    $frames->setRelation('model', $post);

    expect($generator->getPath($original))->toBe('originals/'.now()->format('Y').'/'.now()->format('m').'/')
        ->and($generator->getPath($frames))->toBe('frames/'.str_repeat('b', 32).'/')
        ->and($generator->getPathForConversions($original))->toBe('previews/'.str_repeat('b', 32).'/');
});

test('post stores original and generates preview/sample conversions on media disk', function () {
    $md5 = str_repeat('c', 32);
    $post = Post::factory()->create(['md5' => $md5]);

    $tmp = sys_get_temp_dir().'/larabooru-post-media-'.uniqid().'.png';
    app(ImageManager::class)->createImage(800, 600)->fill('#00ff00')->encodeUsingFormat(Format::PNG)->save($tmp);

    $media = $post->addMedia($tmp)
        ->usingFileName($md5.'.png')
        ->toMediaCollection('original');

    $relative = $media->getPathRelativeToRoot();

    expect($relative)->toBe('originals/'.now()->format('Y').'/'.now()->format('m').'/'.$md5.'.png')
        ->and(Storage::disk('media')->exists($relative))->toBeTrue()
        ->and($post->getMedia('original'))->toHaveCount(1);

    foreach (['preview', 'sample'] as $conversion) {
        $conversionPath = $media->getPathRelativeToRoot($conversion);
        expect($conversionPath)->toStartWith('previews/'.$md5.'/')
            ->and(Storage::disk('media')->exists($conversionPath))->toBeTrue();
    }

    $post->clearMediaCollection('original');
    $post->delete();
});
