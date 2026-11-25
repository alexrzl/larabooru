<?php

use App\Models\JobTask;
use App\Models\User;
use App\Notifications\JobFailedNotification;
use App\Services\Media\JobFailureReporter;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;

/**
 * Реакция на упавшую задачу (TZ_DEVELOPER.md 3.2, 6.5).
 */
test('failure reporter marks job task failed and notifies admins', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Notification::fake();

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $task = JobTask::factory()->create();

    app(JobFailureReporter::class)->report($task->id, 'TestJob', new RuntimeException('boom'));

    $task->refresh();

    expect($task->status)->toBe(JobTask::STATUS_FAILED)
        ->and($task->error_message)->toBe('boom');

    Notification::assertSentTo($admin, JobFailedNotification::class);
});

test('failure reporter works without a job task', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Notification::fake();

    app(JobFailureReporter::class)->report(null, 'TestJob', null);

    Notification::assertNothingSent();
});

/**
 * С22 пост-ревью 2026-11-23: текст ошибки уходит в job_tasks и админам,
 * поэтому абсолютные пути сервера в нём маскируются.
 */
test('failure reporter masks absolute paths in the stored message', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Notification::fake();

    $task = JobTask::factory()->create();

    app(JobFailureReporter::class)->report(
        $task->id,
        'TestJob',
        new RuntimeException('/var/www/html/storage/app/media/tmp/x.webp: broken'),
    );

    expect($task->refresh()->error_message)->toBe('…/x.webp: broken');
});
