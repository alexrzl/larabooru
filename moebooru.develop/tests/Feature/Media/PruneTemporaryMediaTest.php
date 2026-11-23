<?php

use Illuminate\Support\Facades\Storage;

/**
 * Чистка брошенных временных файлов `tmp/` (Д1, вектор 3 пост-ревью 2026-11-23).
 */
beforeEach(function () {
    Storage::fake((string) config('media.disk', 'media'));
});

function pruneFixture(string $path, int $ageHours, bool $directory = false): void
{
    $disk = Storage::disk((string) config('media.disk', 'media'));

    if ($directory) {
        $disk->makeDirectory($path);
    } else {
        $disk->put($path, 'temp');
    }

    touch($disk->path($path), now()->subHours($ageHours)->getTimestamp());
}

test('stale temporary files are removed and fresh ones are kept', function () {
    $disk = Storage::disk((string) config('media.disk', 'media'));

    pruneFixture('tmp/stale.png', 48);
    pruneFixture('tmp/fresh.png', 1);
    pruneFixture('tmp/frames-7/0.webp', 48);

    $this->artisan('media:prune-temporary')->assertSuccessful();

    expect($disk->exists('tmp/stale.png'))->toBeFalse()
        ->and($disk->exists('tmp/frames-7/0.webp'))->toBeFalse()
        ->and($disk->exists('tmp/fresh.png'))->toBeTrue()
        ->and($disk->directoryExists('tmp/frames-7'))->toBeFalse();
});

test('permanent media outside tmp/ is never touched', function () {
    $disk = Storage::disk((string) config('media.disk', 'media'));

    pruneFixture('originals/2026/11/keep.png', 24 * 30);
    pruneFixture('avatars/keep.png', 24 * 30);

    $this->artisan('media:prune-temporary')->assertSuccessful();

    expect($disk->exists('originals/2026/11/keep.png'))->toBeTrue()
        ->and($disk->exists('avatars/keep.png'))->toBeTrue();
});

test('the age threshold can be overridden with an option', function () {
    $disk = Storage::disk((string) config('media.disk', 'media'));

    pruneFixture('tmp/two-hours.png', 3);

    $this->artisan('media:prune-temporary')->assertSuccessful();
    expect($disk->exists('tmp/two-hours.png'))->toBeTrue();

    pruneFixture('tmp/two-hours.png', 3);
    $this->artisan('media:prune-temporary', ['--hours' => 1])->assertSuccessful();
    expect($disk->exists('tmp/two-hours.png'))->toBeFalse();
});

test('a missing tmp directory is not an error', function () {
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $disk->deleteDirectory('tmp');

    $this->artisan('media:prune-temporary')->assertSuccessful();
});
