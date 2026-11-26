<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Редактирование своих сообщений: отметка `edited_at`.
 *
 * Комментарии и DMail остаются append-only по `created_at` (UPDATED_AT = null);
 * правка фиксируется отдельным полем, чтобы в интерфейсе можно было показать
 * «изменено», не ломая историю.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('is_spam');
        });

        Schema::table('dmails', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('has_seen');
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });

        Schema::table('dmails', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
};
