<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ответы на комментарии: `comments.parent_id`.
 *
 * Вложенность — один уровень (ответы на ответы схлопываются под корнем),
 * поэтому глубина не ограничивается схемой, а нормализуется в Action.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->foreignId('parent_id')
                ->nullable()
                ->after('post_id')
                ->constrained('comments')
                ->nullOnDelete();

            $table->index(['post_id', 'parent_id']);
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropIndex(['post_id', 'parent_id']);
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
