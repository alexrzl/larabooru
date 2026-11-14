<?php

use App\Models\Ban;
use App\Models\IpBan;
use App\Models\IpLog;
use App\Models\TagSubscription;
use App\Models\User;
use App\Models\UserBlacklistedTag;
use App\Models\UserProfile;
use App\Models\UserRecord;
use App\Models\UserSetting;

/**
 * AI-Фаза 3, батч A: модели пользователей и доступа (docs/ai-phase-03.md).
 * Для каждой модели — создание через фабрику и проверка связей.
 */
test('user profile belongs to a user', function () {
    $profile = UserProfile::factory()->create();

    expect($profile->user)->toBeInstanceOf(User::class)
        ->and($profile->user->profile->is($profile))->toBeTrue();
});

test('user settings cast types and belong to a user', function () {
    $settings = UserSetting::factory()->create();

    expect($settings->per_page)->toBeInt()
        ->and($settings->show_samples)->toBeBool()
        ->and($settings->comment_filter)->toBe('')
        ->and($settings->user)->toBeInstanceOf(User::class);
});

test('user blacklisted tags store a native array', function () {
    $blacklist = UserBlacklistedTag::factory()->create(['tags' => ['loli', 'guro']]);

    expect($blacklist->fresh()->tags)->toBe(['loli', 'guro'])
        ->and($blacklist->user)->toBeInstanceOf(User::class);
});

test('tag subscription generates a public ulid and belongs to a user', function () {
    $subscription = TagSubscription::factory()->create();

    expect($subscription->ulid)->toHaveLength(26)
        ->and($subscription->user)->toBeInstanceOf(User::class)
        ->and($subscription->user->tagSubscriptions)->toHaveCount(1);
});

test('ip logs are append-only and belong to a user', function () {
    $log = IpLog::factory()->create();

    expect($log->created_at)->not->toBeNull()
        ->and($log->getAttribute('updated_at'))->toBeNull()
        ->and($log->user)->toBeInstanceOf(User::class)
        ->and($log->user->ipLogs)->toHaveCount(1);
});

test('bans belong to the banned user and the moderator', function () {
    $ban = Ban::factory()->create();

    expect($ban->user)->toBeInstanceOf(User::class)
        ->and($ban->bannedBy)->toBeInstanceOf(User::class)
        ->and($ban->expires_at)->toBeNull()
        ->and($ban->user->bans)->toHaveCount(1);
});

test('ip bans reference the moderator and keep ip', function () {
    $ban = IpBan::factory()->create();

    expect($ban->bannedBy)->toBeInstanceOf(User::class)
        ->and($ban->ip_addr)->not->toBeEmpty();
});

test('user records belong to the user and the reporter', function () {
    $record = UserRecord::factory()->create();

    expect($record->user)->toBeInstanceOf(User::class)
        ->and($record->reportedBy)->toBeInstanceOf(User::class)
        ->and($record->is_positive)->toBeTrue()
        ->and($record->user->records)->toHaveCount(1);
});
