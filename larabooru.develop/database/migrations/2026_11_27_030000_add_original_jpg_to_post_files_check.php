<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Новый тип артефакта: `original_jpg` — JPG полного размера для PNG-оригиналов
 * (пункт «Скачать увеличенную версию», согласовано 2026-11-27).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE post_files DROP CONSTRAINT IF EXISTS post_files_type_check');
        DB::statement("ALTER TABLE post_files ADD CONSTRAINT post_files_type_check CHECK (type IN ('original','original_jpg','preview','sample','frame'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE post_files DROP CONSTRAINT IF EXISTS post_files_type_check');
        DB::statement("ALTER TABLE post_files ADD CONSTRAINT post_files_type_check CHECK (type IN ('original','preview','sample','frame'))");
    }
};
