<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Защита тега от изменений (согласовано 2026-11-27).
 *
 * Флаг `is_protected` запрещает автоматические изменения тега (одобрение
 * алиасов и импликаций, которые переименовывают/сливают теги). Ручные правки
 * по-прежнему доступны только админу и модератору.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->boolean('is_protected')->default(false)->after('is_disabled');
        });
    }

    public function down(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('is_protected');
        });
    }
};
