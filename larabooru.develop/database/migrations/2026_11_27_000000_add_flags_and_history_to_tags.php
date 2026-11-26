<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Теги: отключение, мягкое удаление и история изменений.
 *
 * - `is_disabled` — тег остаётся в БД и на старых постах, но не предлагается
 *   в автодополнении, не применяется к новым постам и скрыт из списка тегов
 *   (кроме модераторов/админов);
 * - `deleted_at` — мягкое удаление: связи и история сохраняются, возможен откат;
 * - `tag_histories` — журнал изменений с `changes` (jsonb: было/стало),
 *   по нему же работает откат.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->boolean('is_disabled')->default(false)->after('is_ambiguous');
            $table->timestamp('deleted_at')->nullable()->after('is_disabled');

            $table->index('is_disabled');
            $table->index('deleted_at');
        });

        Schema::create('tag_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->jsonb('changes')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['tag_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_histories');

        Schema::table('tags', function (Blueprint $table) {
            $table->dropIndex(['is_disabled']);
            $table->dropIndex(['deleted_at']);
            $table->dropColumn(['is_disabled', 'deleted_at']);
        });
    }
};
