<?php

use App\Models\Tag;
use App\Models\TagHistory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Массовые операции над тегами (волна 15, `TODO.md`).
 *
 * Выделение — только текущая страница (≤ 60 id); защищённые теги отклоняют всю
 * пачку; история пишется отдельной записью на каждый тег; повтор действия
 * (тег уже в целевом состоянии) не плодит записи.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function bulkModerator(): User
{
    return tap(User::factory()->create())->assignRole('moderator');
}

function bulkUser(): User
{
    return tap(User::factory()->create())->assignRole('user');
}

test('guests cannot run bulk operations', function () {
    $tag = Tag::factory()->create();

    $this->patch('/tags/bulk', ['ids' => [$tag->id], 'action' => 'disable'])
        ->assertRedirect(route('login'));
});

test('a regular user is forbidden', function () {
    $tag = Tag::factory()->create();

    $this->actingAs(bulkUser())
        ->patch('/tags/bulk', ['ids' => [$tag->id], 'action' => 'disable'])
        ->assertForbidden();
});

test('several tags change category at once with history entries', function () {
    $tags = Tag::factory()->count(3)->create(['category' => Tag::CATEGORY_GENERAL]);

    $this->actingAs(bulkModerator())
        ->patch('/tags/bulk', [
            'ids' => $tags->pluck('id')->all(),
            'action' => 'category',
            'category' => Tag::CATEGORY_CHARACTER,
        ])
        ->assertRedirect()
        ->assertSessionHas('success', __('tags.bulk_applied', ['count' => 3]));

    foreach ($tags as $tag) {
        expect(Tag::query()->find($tag->id)?->category)->toBe(Tag::CATEGORY_CHARACTER);

        $history = TagHistory::query()
            ->where('tag_id', $tag->id)
            ->where('action', 'update')
            ->first();

        expect($history)->not->toBeNull()
            ->and($history->changes['category'])->toEqual([
                'from' => Tag::CATEGORY_GENERAL,
                'to' => Tag::CATEGORY_CHARACTER,
            ]);
    }
});

test('disable and enable work in bulk with history entries', function () {
    $tags = Tag::factory()->count(2)->create();
    $moderator = bulkModerator();

    $this->actingAs($moderator)
        ->patch('/tags/bulk', [
            'ids' => $tags->pluck('id')->all(),
            'action' => 'disable',
        ])
        ->assertSessionHas('success', __('tags.bulk_applied', ['count' => 2]));

    foreach ($tags as $tag) {
        expect(Tag::query()->find($tag->id)?->is_disabled)->toBeTrue()
            ->and(TagHistory::query()->where('tag_id', $tag->id)->where('action', 'disable')->count())->toBe(1);
    }

    $this->actingAs($moderator)
        ->patch('/tags/bulk', [
            'ids' => $tags->pluck('id')->all(),
            'action' => 'enable',
        ])
        ->assertSessionHas('success', __('tags.bulk_applied', ['count' => 2]));

    foreach ($tags as $tag) {
        expect(Tag::query()->find($tag->id)?->is_disabled)->toBeFalse()
            ->and(TagHistory::query()->where('tag_id', $tag->id)->where('action', 'enable')->count())->toBe(1);
    }
});

test('delete and restore work in bulk', function () {
    $tags = Tag::factory()->count(2)->create();
    $moderator = bulkModerator();
    $ids = $tags->pluck('id')->all();

    $this->actingAs($moderator)
        ->patch('/tags/bulk', ['ids' => $ids, 'action' => 'delete'])
        ->assertSessionHas('success', __('tags.bulk_applied', ['count' => 2]));

    foreach ($ids as $id) {
        expect(Tag::withTrashed()->find($id)?->trashed())->toBeTrue()
            ->and(TagHistory::query()->where('tag_id', $id)->where('action', 'delete')->count())->toBe(1);
    }

    // Восстановление видит мягко удалённые: `withTrashed()` в сервисе.
    $this->actingAs($moderator)
        ->patch('/tags/bulk', ['ids' => $ids, 'action' => 'restore'])
        ->assertSessionHas('success', __('tags.bulk_applied', ['count' => 2]));

    foreach ($ids as $id) {
        expect(Tag::withTrashed()->find($id)?->trashed())->toBeFalse()
            ->and(TagHistory::query()->where('tag_id', $id)->where('action', 'restore')->count())->toBe(1);
    }
});

test('a protected tag rejects the whole batch', function () {
    $normal = Tag::factory()->create(['category' => Tag::CATEGORY_GENERAL]);
    $protected = Tag::factory()->create([
        'name' => 'protected_one',
        'slug' => 'protected_one',
        'category' => Tag::CATEGORY_GENERAL,
        'is_protected' => true,
    ]);

    $this->actingAs(bulkModerator())
        ->patch('/tags/bulk', [
            'ids' => [$normal->id, $protected->id],
            'action' => 'category',
            'category' => Tag::CATEGORY_META,
        ])
        ->assertSessionHasErrors([
            'ids' => __('tags.bulk_protected', ['tags' => 'protected_one']),
        ]);

    expect(Tag::query()->find($normal->id)?->category)->toBe(Tag::CATEGORY_GENERAL)
        ->and(Tag::query()->find($protected->id)?->category)->toBe(Tag::CATEGORY_GENERAL)
        ->and(TagHistory::query()->count())->toBe(0);
});

test('protection blocks every bulk action, not only category', function () {
    $moderator = bulkModerator();

    $payloads = [
        ['action' => 'category', 'category' => Tag::CATEGORY_META],
        ['action' => 'disable'],
        ['action' => 'enable'],
        ['action' => 'delete'],
        ['action' => 'restore'],
    ];

    foreach ($payloads as $payload) {
        $normal = Tag::factory()->create(['category' => Tag::CATEGORY_GENERAL]);
        $protected = Tag::factory()->create([
            'name' => 'protected_'.$payload['action'],
            'slug' => 'protected_'.$payload['action'],
            'category' => Tag::CATEGORY_GENERAL,
            'is_protected' => true,
        ]);

        $this->actingAs($moderator)
            ->patch('/tags/bulk', [
                'ids' => [$normal->id, $protected->id],
                ...$payload,
            ])
            ->assertSessionHasErrors('ids');

        $fresh = Tag::withTrashed()->find($normal->id);

        expect($fresh?->category)->toBe(Tag::CATEGORY_GENERAL)
            ->and($fresh?->is_disabled)->toBeFalse()
            ->and($fresh?->trashed())->toBeFalse()
            ->and(TagHistory::query()
                ->whereIn('tag_id', [$normal->id, $protected->id])
                ->count())->toBe(0);
    }
});

test('tags already in the target state are skipped without history spam', function () {
    $enabled = Tag::factory()->create();
    $disabled = Tag::factory()->create(['is_disabled' => true]);

    $this->actingAs(bulkModerator())
        ->patch('/tags/bulk', [
            'ids' => [$enabled->id, $disabled->id],
            'action' => 'disable',
        ])
        ->assertSessionHas('success', __('tags.bulk_applied', ['count' => 1]));

    expect(TagHistory::query()->where('tag_id', $enabled->id)->count())->toBe(1)
        ->and(TagHistory::query()->where('tag_id', $disabled->id)->count())->toBe(0);
});

test('a batch with no changes reports no changes', function () {
    $tag = Tag::factory()->create(['is_disabled' => true]);

    $this->actingAs(bulkModerator())
        ->patch('/tags/bulk', ['ids' => [$tag->id], 'action' => 'disable'])
        ->assertSessionHas('success', __('tags.bulk_nothing'));

    expect(TagHistory::query()->count())->toBe(0);
});

test('bulk validation rejects empty, unknown, oversized and invalid requests', function () {
    $moderator = bulkModerator();

    $this->actingAs($moderator)
        ->patch('/tags/bulk', ['ids' => [], 'action' => 'disable'])
        ->assertSessionHasErrors('ids');

    $this->actingAs($moderator)
        ->patch('/tags/bulk', ['ids' => [999_999], 'action' => 'disable'])
        ->assertSessionHasErrors('ids.0');

    $tooMany = Tag::factory()->count(61)->create()->pluck('id')->all();

    $this->actingAs($moderator)
        ->patch('/tags/bulk', ['ids' => $tooMany, 'action' => 'disable'])
        ->assertSessionHasErrors('ids');

    $tag = Tag::factory()->create();

    $this->actingAs($moderator)
        ->patch('/tags/bulk', ['ids' => [$tag->id], 'action' => 'explode'])
        ->assertSessionHasErrors('action');

    $this->actingAs($moderator)
        ->patch('/tags/bulk', ['ids' => [$tag->id], 'action' => 'category'])
        ->assertSessionHasErrors('category');
});
