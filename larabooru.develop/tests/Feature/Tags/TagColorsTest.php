<?php

use App\Models\Tag;
use App\Models\TagCategoryColor;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Цвета групп тегов: назначает только администратор, применяются к категории.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('admin sets color for a tag category', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->patch('/tags/colors', ['colors' => [Tag::CATEGORY_CHARACTER => '#ff8800']])
        ->assertRedirect();

    expect(TagCategoryColor::query()->whereKey(Tag::CATEGORY_CHARACTER)->value('color'))
        ->toBe('#FF8800');
});

test('regular user cannot change tag category colors', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)
        ->patch('/tags/colors', ['colors' => [Tag::CATEGORY_GENERAL => '#123456']])
        ->assertForbidden();

    expect(TagCategoryColor::query()->count())->toBe(0);
});

test('invalid color value is rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->patch('/tags/colors', ['colors' => [Tag::CATEGORY_META => 'red']])
        ->assertSessionHasErrors('colors.'.Tag::CATEGORY_META);
});
