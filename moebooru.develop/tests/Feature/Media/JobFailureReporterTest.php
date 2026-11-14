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
