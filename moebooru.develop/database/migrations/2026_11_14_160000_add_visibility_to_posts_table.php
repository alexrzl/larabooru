<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Видимость поста (ADR-0020): public | unlisted | private.
 *
 * Единственное осознанное расширение схемы раздела 4 (TZ_DEVELOPER.md 4.2 дополнен полем).
 * Колонка добавляется через Schema::table, чтобы её видел статический анализ (Larastan);
 * CHECK-констрейнт и индекс — сырым SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('visibility', 16)->default('public');
        });

        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_visibility_check CHECK (visibility IN ('public','unlisted','private'))");

        // Листинги/поиск фильтруют по видимости вместе со статусом.
        DB::statement('CREATE INDEX posts_visibility_status_index ON posts (visibility, status)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS posts_visibility_status_index');

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('visibility');
        });
    }
};
