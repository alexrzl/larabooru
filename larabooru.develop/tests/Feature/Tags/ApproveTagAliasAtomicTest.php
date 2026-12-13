<?php

use App\Actions\Tags\ApproveTagAliasAction;
use App\Jobs\ApplyTagAliasJob;
use App\Models\ModerationAction;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;

/**
 * B4 ревью 2026-12-12: одобрение алиаса атомарно — `is_pending` меняется
 * условным UPDATE, журнал и джоба создаются в той же транзакции. Двойное
 * одобрение даёт ошибку, одну запись журнала и одну джобу.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

function atomicAliasTag(string $name, bool $protected = false): Tag
{
    return Tag::query()->create([
        'name' => $name,
        'slug' => str_replace('_', '-', $name),
        'category' => Tag::CATEGORY_GENERAL,
        'is_protected' => $protected,
    ]);
}

function atomicAlias(Tag $source, Tag $target, User $admin): TagAlias
{
    return TagAlias::query()->create([
        'name' => $source->name,
        'alias_id' => $target->id,
        'is_pending' => true,
        'creator_id' => $admin->id,
    ]);
}

test('approving an alias twice approves once and dispatches one job', function () {
    Bus::fake([ApplyTagAliasJob::class]);

    $source = atomicAliasTag('nekomimi');
    $target = atomicAliasTag('cat_ears');
    $alias = atomicAlias($source, $target, $this->admin);

    $action = app(ApproveTagAliasAction::class);
    $action->execute($this->admin, $alias);

    expect($alias->refresh()->is_pending)->toBeFalse();

    expect(fn () => $action->execute($this->admin, $alias->refresh()))
        ->toThrow(ValidationException::class);

    expect(ModerationAction::query()->where('action', 'tag_alias_approve')->count())->toBe(1);

    Bus::assertDispatchedTimes(ApplyTagAliasJob::class, 1);
});

test('a protected target leaves the alias pending', function () {
    $source = atomicAliasTag('nekomimi_protected');
    $target = atomicAliasTag('cat_ears_protected', protected: true);
    $alias = atomicAlias($source, $target, $this->admin);

    expect(fn () => app(ApproveTagAliasAction::class)->execute($this->admin, $alias))
        ->toThrow(ValidationException::class);

    expect($alias->refresh()->is_pending)->toBeTrue()
        ->and(ModerationAction::query()->where('action', 'tag_alias_approve')->count())->toBe(0);
});

test('a soft-deleted target leaves the alias pending', function () {
    Bus::fake([ApplyTagAliasJob::class]);

    $source = atomicAliasTag('nekomimi_trashed');
    $target = atomicAliasTag('cat_ears_trashed');
    $alias = atomicAlias($source, $target, $this->admin);

    $target->delete();

    expect(fn () => app(ApproveTagAliasAction::class)->execute($this->admin, $alias))
        ->toThrow(ValidationException::class);

    expect($alias->refresh()->is_pending)->toBeTrue()
        ->and(ModerationAction::query()->where('action', 'tag_alias_approve')->count())->toBe(0);

    Bus::assertNotDispatched(ApplyTagAliasJob::class);
});
