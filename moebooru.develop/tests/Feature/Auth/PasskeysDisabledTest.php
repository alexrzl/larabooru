<?php

use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Features;

/**
 * Решение Фазы 0 (ADR-0012): таблица `passkeys` создаётся миграциями,
 * но фича Passkeys на старте НЕ включена.
 */
test('passkeys feature is disabled on start', function () {
    expect(Features::canManagePasskeys())->toBeFalse();
});

test('passkeys table exists for later enablement', function () {
    expect(Schema::hasTable('passkeys'))->toBeTrue();
});
