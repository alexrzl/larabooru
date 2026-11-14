<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * post_frames — кадры анимаций (GIF / анимированный WebP) (TZ_AI.md 2.2, 1.4.3).
 * Извлекает ImageService через sliceAnimation (Фаза 3, разработчик).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_frames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->unsignedInteger('frame_index');
            $table->boolean('is_active')->default(true);
            $table->string('file_path');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();

            $table->index(['post_id', 'frame_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_frames');
    }
};
