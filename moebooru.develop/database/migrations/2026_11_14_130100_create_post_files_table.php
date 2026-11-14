<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * post_files — артефакты поста (TZ_DEVELOPER.md 4.3, 1.4.3).
 * type = original | preview | sample | frame. Индекс (post_id, type).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('disk', 32)->default('media');
            $table->string('path');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->bigInteger('size')->nullable();
            $table->bigInteger('crc32')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['post_id', 'type']);
        });

        DB::statement("ALTER TABLE post_files ADD CONSTRAINT post_files_type_check CHECK (type IN ('original','preview','sample','frame'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('post_files');
    }
};
