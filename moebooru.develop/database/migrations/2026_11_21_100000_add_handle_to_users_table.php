<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Публичный handle пользователя (ADR-0023): короткий уникальный идентификатор
 * для поиска, упоминаний и ссылок `/users/{handle}`.
 *
 * Бэкфилл: локальная часть e-mail, нормализованная в `[a-z0-9_.-]`, с
 * дедупликацией суффиксом `_2`, `_3`. Затем колонка становится NOT NULL,
 * добавляется unique-индекс.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('handle', 32)->nullable()->after('name');
        });

        $used = [];

        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $row) {
            $local = (string) strtok((string) $row->email, '@');
            $base = trim((string) preg_replace('/[^a-z0-9_.-]+/', '_', strtolower($local)), '_.-');

            if (mb_strlen($base) < 3) {
                $base = 'user';
            }

            $base = mb_substr($base, 0, 24);
            $handle = $base;
            $suffix = 1;

            while (in_array($handle, $used, true) || DB::table('users')->where('handle', $handle)->exists()) {
                $suffix++;
                $handle = $base.'_'.$suffix;
            }

            $used[] = $handle;

            DB::table('users')->where('id', $row->id)->update(['handle' => $handle]);
        }

        DB::statement('ALTER TABLE users ALTER COLUMN handle SET NOT NULL');

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('handle');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['handle']);
            $table->dropColumn('handle');
        });
    }
};
