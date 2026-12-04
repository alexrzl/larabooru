<?php

use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Models\UserProfile;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Очистка осиротевших файлов медиа (волна 14, TODO «Очистка медиа-мусора»).
 *
 * Осиротевший — файл без строки в `post_files`/`post_frames`/`user_profiles.avatar_path`.
 * По умолчанию команда только отчитывается; перенос в карантин и удаление
 * просроченных наборов — с `--delete`.
 */
beforeEach(function () {
    Storage::fake((string) config('media.disk', 'media'));
});

/** Кладёт файл на медиа-диск и старит его (в часах). */
function orphanFixture(string $path, int $ageHours = 48): void
{
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $disk->put($path, 'orphan');

    touch($disk->path($path), now()->subHours($ageHours)->getTimestamp());
}

function mediaDisk(): Filesystem
{
    return Storage::disk((string) config('media.disk', 'media'));
}

test('the default run is a report and moves nothing', function () {
    orphanFixture('originals/2026/12/orphan.png');

    $this->artisan('media:prune-orphans')->assertSuccessful();

    expect(mediaDisk()->exists('originals/2026/12/orphan.png'))->toBeTrue()
        ->and(mediaDisk()->allFiles('quarantine'))->toBe([]);
});

test('--delete moves orphans into a dated quarantine batch', function () {
    orphanFixture('originals/2026/12/orphan.png');

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();

    $batch = 'quarantine/'.now()->format('Y-m-d');

    expect(mediaDisk()->exists('originals/2026/12/orphan.png'))->toBeFalse()
        ->and(mediaDisk()->exists($batch.'/originals/2026/12/orphan.png'))->toBeTrue();
});

test('files referenced by the database are kept', function () {
    $post = Post::factory()->create();

    orphanFixture('originals/2026/12/live.png');
    PostFile::factory()->create([
        'post_id' => $post->id,
        'type' => PostFile::TYPE_ORIGINAL,
        'path' => 'originals/2026/12/live.png',
    ]);

    orphanFixture('frames/abc/0.webp');
    PostFrame::factory()->create(['post_id' => $post->id, 'file_path' => 'frames/abc/0.webp']);

    orphanFixture('avatars/live-avatar.png');
    UserProfile::factory()->create(['avatar_path' => 'avatars/live-avatar.png']);

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();

    expect(mediaDisk()->exists('originals/2026/12/live.png'))->toBeTrue()
        ->and(mediaDisk()->exists('frames/abc/0.webp'))->toBeTrue()
        ->and(mediaDisk()->exists('avatars/live-avatar.png'))->toBeTrue();
});

test('fresh files are kept: the processing job may not have written post_files yet', function () {
    orphanFixture('originals/2026/12/fresh.png', 1);

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();

    expect(mediaDisk()->exists('originals/2026/12/fresh.png'))->toBeTrue();
});

test('the age threshold can be overridden with an option', function () {
    orphanFixture('originals/2026/12/two-hours.png', 3);

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();
    expect(mediaDisk()->exists('originals/2026/12/two-hours.png'))->toBeTrue();

    $this->artisan('media:prune-orphans', ['--delete' => true, '--hours' => 1])->assertSuccessful();
    expect(mediaDisk()->exists('originals/2026/12/two-hours.png'))->toBeFalse();
});

test('a non-numeric age is rejected', function () {
    orphanFixture('originals/2026/12/orphan.png');

    $this->artisan('media:prune-orphans', ['--delete' => true, '--hours' => 'abc'])
        ->assertExitCode(1);

    expect(mediaDisk()->exists('originals/2026/12/orphan.png'))->toBeTrue();
});

test('explicit zero hours disables the age guard', function () {
    orphanFixture('originals/2026/12/fresh.png', 1);

    $this->artisan('media:prune-orphans', ['--delete' => true, '--hours' => 0])->assertSuccessful();

    expect(mediaDisk()->exists('originals/2026/12/fresh.png'))->toBeFalse();
});

test('tmp and directories outside the scope are never touched', function () {
    orphanFixture('tmp/leftover.png');
    orphanFixture('responsive/abc/leftover.webp');

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();

    expect(mediaDisk()->exists('tmp/leftover.png'))->toBeTrue()
        ->and(mediaDisk()->exists('responsive/abc/leftover.webp'))->toBeTrue();
});

test('expired quarantine batches are purged and fresh ones are kept', function () {
    $expiredDate = now()->subDays((int) config('media.orphans.quarantine_ttl_days', 7) + 1)->format('Y-m-d');
    mediaDisk()->put("quarantine/{$expiredDate}/originals/old.png", 'old');

    $fresh = 'quarantine/'.now()->format('Y-m-d').'/originals/fresh.png';
    mediaDisk()->put($fresh, 'fresh');

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();

    expect(mediaDisk()->directoryExists("quarantine/{$expiredDate}"))->toBeFalse()
        ->and(mediaDisk()->exists($fresh))->toBeTrue();
});

test('the report does not purge the quarantine', function () {
    $expiredDate = now()->subDays((int) config('media.orphans.quarantine_ttl_days', 7) + 1)->format('Y-m-d');
    mediaDisk()->put("quarantine/{$expiredDate}/originals/old.png", 'old');

    $this->artisan('media:prune-orphans')->assertSuccessful();

    expect(mediaDisk()->exists("quarantine/{$expiredDate}/originals/old.png"))->toBeTrue();
});

test('hidden service files are kept', function () {
    // `.gitignore` — заглушка структуры каталога в репозитории, а не мусор.
    orphanFixture('originals/.gitignore');

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();

    expect(mediaDisk()->exists('originals/.gitignore'))->toBeTrue();
});

test('quarantine batches with unexpected names are kept', function () {
    mediaDisk()->put('quarantine/manual/originals/x.png', 'manual');

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();

    expect(mediaDisk()->exists('quarantine/manual/originals/x.png'))->toBeTrue();
});

test('a missing media directory is not an error', function () {
    mediaDisk()->deleteDirectory('originals');

    $this->artisan('media:prune-orphans', ['--delete' => true])->assertSuccessful();
});
